<aside class="lead-sidebar">

    <div class="action-card">
        <div class="action-card__head">
            <span class="action-card__title">
                <span class="material-icons">bolt</span>
                {{ translate('Quick_Actions') }}
            </span>
        </div>
        <ul class="quick-links">
            @if(!empty($whatsappChatUrl) && empty($linkedWhatsAppBooking))
                <li><a href="{{ $whatsappChatUrl }}" target="_blank" rel="noopener noreferrer"><span class="material-icons">chat</span> {{ translate('View_AI_chat') }}</a></li>
            @endif
            @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && !empty($isPendingCustomerStatus) && empty($linkedWhatsAppBooking))
                <li><a href="{{ route('admin.booking.create-from-lead', ['lead' => $lead->id, 'context' => !empty($inModal) ? 'lead_modal' : 'lead']) }}" class="workflow-gated-link" data-workflow-action="{{ \Modules\AdminModule\Support\WorkflowStepDefinitions::ACTION_LEAD_CREATE_BOOKING }}" data-ai-focus="create_booking" @if(!empty($inModal)) target="_top" rel="noopener" @endif><span class="material-icons">add_circle</span> {{ translate('Create_Booking_for_this_Lead') }}</a></li>
            @endif
            @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER)
                @can('lead_outbound_enquiry_add')
                    <li>
                        <button type="button"
                                class="quick-link-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#addOutboundEnquiryModal">
                            <span class="material-icons">add</span> {{ translate('Add_Outbound_Enquiry') }}
                        </button>
                    </li>
                @endcan
            @endif
            @if(!empty($hasScheduledFollowup))
                <li>
                    <button type="button"
                            class="quick-link-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#addFollowupModal"
                            data-followup-mode="take">
                        <span class="material-icons">event_available</span> {{ translate('Take_Follow_up') }}
                    </button>
                </li>
            @elseif(empty($hasPendingFollowup))
                <li>
                    <button type="button"
                            class="quick-link-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#addFollowupModal"
                            data-followup-mode="add"
                            data-ai-focus="add_followup">
                        <span class="material-icons">event</span> {{ translate('Add_Follow_up') }}
                    </button>
                </li>
            @endif
        </ul>
    </div>

    <div class="action-card" id="lead-other-phone-card">
        <div class="action-card__head">
            <span class="action-card__title">
                <span class="material-icons">phonelink_setup</span>
                {{ translate('Other_phones') ?: 'Other phones' }}
            </span>
        </div>
        <div class="action-card__body">
            @php $linkedPhoneInfo = $linkedPhoneInfo ?? ['other_phones' => [], 'linked_as' => null]; @endphp

            @php
                $delinkConfirm = translate('Confirm_delink_other_phone')
                    ?: 'Remove this other-phone link? Matching will treat the numbers as separate again. Already-merged history is not moved back.';
            @endphp

            @if(!empty($linkedPhoneInfo['linked_as']))
                <div class="mb-2">
                    <span class="chip chip--info">{{ translate('Linked_as_other_phone') ?: 'Linked as other phone' }}</span>
                    <div class="small text-muted mt-1 mb-0">
                        {{ translate('Belongs_to') ?: 'Belongs to' }}:
                        <strong>{{ $linkedPhoneInfo['linked_as']['owner_label'] ?? '—' }}</strong>
                        @if(in_array(($linkedPhoneInfo['linked_as']['owner_type'] ?? ''), ['provider_lead', 'customer_lead'], true) && !empty($linkedPhoneInfo['linked_as']['owner_id']))
                            · <a href="{{ route('admin.lead.show', $linkedPhoneInfo['linked_as']['owner_id']) }}" @if(!empty($inModal)) target="_top" @endif>#{{ $linkedPhoneInfo['linked_as']['owner_id'] }}</a>
                        @endif
                    </div>
                    @can('lead_update')
                        @if(in_array(($linkedPhoneInfo['linked_as']['owner_type'] ?? ''), ['provider_lead', 'customer_lead'], true) && !empty($linkedPhoneInfo['linked_as']['owner_id']))
                            @php
                                $finishMergeTargetId = (int) $linkedPhoneInfo['linked_as']['owner_id'];
                                $finishMergeConfirm = translate('Confirm_finish_other_phone_merge')
                                    ?: ('Move all follow-ups, calls, and history from this lead into #'.$finishMergeTargetId.' and archive this lead?');
                                $finishMergeLabel = translate('Move_all_data_into_linked_lead')
                                    ?: ('Move all data into #'.$finishMergeTargetId);
                            @endphp
                            <form method="post"
                                  action="{{ route('admin.lead.other-phone.finish-merge', $lead->id) }}"
                                  class="mt-2"
                                  data-turbo="false"
                                  data-once-submit
                                  onsubmit="return confirm(@json($finishMergeConfirm));">
                                @csrf
                                @if(!empty($inModal))
                                    <input type="hidden" name="in_modal" value="1">
                                @endif
                                <button type="submit" class="ld-btn ld-btn-primary w-100 justify-content-center">
                                    <span class="material-icons">merge_type</span>
                                    {{ $finishMergeLabel }}
                                </button>
                            </form>
                        @endif
                        @php
                            $linkedAsDigits = $linkedPhoneInfo['linked_as']['phone_digits']
                                ?? \Modules\LeadManagement\Services\PartyPhoneDirectory::normalizeDigits((string) $lead->phone_number);
                        @endphp
                        @if(!empty($linkedAsDigits))
                            <form method="post"
                                  action="{{ route('admin.lead.other-phone.unlink', $lead->id) }}"
                                  class="mt-2"
                                  data-turbo="false"
                                  data-once-submit
                                  onsubmit="return confirm(@json($delinkConfirm));">
                                @csrf
                                <input type="hidden" name="phone" value="{{ $linkedAsDigits }}">
                                @if(!empty($inModal))
                                    <input type="hidden" name="in_modal" value="1">
                                @endif
                                <button type="submit" class="ld-btn ld-btn-ghost w-100 justify-content-center text-danger">
                                    <span class="material-icons">link_off</span>
                                    {{ translate('Delink_other_phone') ?: 'Delink' }}
                                </button>
                            </form>
                        @endif
                    @endcan
                </div>
            @endif

            @if(!empty($linkedPhoneInfo['other_phones']))
                <ul class="list-unstyled mb-2 small">
                    @foreach($linkedPhoneInfo['other_phones'] as $otherPhone)
                        <li class="mb-2 pb-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div>
                                    <a href="tel:{{ preg_replace('/\s+/', '', $otherPhone['display'] ?? '') }}" class="fw-semibold text-decoration-none">
                                        {{ $otherPhone['display'] ?? $otherPhone['phone_digits'] }}
                                    </a>
                                    @include('adminmodule::partials._copy-phone-btn', ['phone' => $otherPhone['display'] ?? $otherPhone['phone_digits'] ?? ''])
                                    @if(!empty($otherPhone['linked_from_label']))
                                        <div class="text-muted">
                                            {{ translate('From_lead') ?: 'From lead' }}:
                                            @if(!empty($otherPhone['linked_from_lead_id']))
                                                <a href="{{ route('admin.lead.show', $otherPhone['linked_from_lead_id']) }}" @if(!empty($inModal)) target="_top" @endif>{{ $otherPhone['linked_from_label'] }}</a>
                                            @else
                                                {{ $otherPhone['linked_from_label'] }}
                                            @endif
                                        </div>
                                    @endif
                                    @if(!empty($otherPhone['created_by_name']) || !empty($otherPhone['created_at']))
                                        <div class="text-muted">
                                            {{ translate('Linked_by') ?: 'Linked by' }}
                                            {{ $otherPhone['created_by_name'] ?? '—' }}
                                            @if(!empty($otherPhone['created_at']))
                                                · {{ $otherPhone['created_at'] }}
                                            @endif
                                        </div>
                                    @endif
                                </div>
                                @can('lead_update')
                                    @if(!empty($otherPhone['phone_digits']))
                                        <form method="post"
                                              action="{{ route('admin.lead.other-phone.unlink', $lead->id) }}"
                                              data-turbo="false"
                                              data-once-submit
                                              onsubmit="return confirm(@json($delinkConfirm));">
                                            @csrf
                                            <input type="hidden" name="phone" value="{{ $otherPhone['phone_digits'] }}">
                                            @if(!empty($inModal))
                                                <input type="hidden" name="in_modal" value="1">
                                            @endif
                                            <button type="submit"
                                                    class="btn btn-link btn-sm text-danger p-0 text-nowrap"
                                                    title="{{ translate('Delink_other_phone') ?: 'Delink' }}">
                                                {{ translate('Delink') ?: 'Delink' }}
                                            </button>
                                        </form>
                                    @endif
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
            @elseif(empty($linkedPhoneInfo['linked_as']))
                <p class="text-muted small mb-2">{{ translate('Link_as_other_phone_help_short') }}</p>
            @endif

            @unless($lead->trashed())
                @can('lead_update')
                    <button type="button"
                            class="ld-btn ld-btn-primary w-100 justify-content-center"
                            data-bs-toggle="modal"
                            data-bs-target="#linkOtherPhoneModal">
                        <span class="material-icons">link</span>
                        {{ translate('Link_as_other_phone') }}
                    </button>
                @endcan
            @endunless
        </div>
    </div>

    <div class="action-card" id="lead-assignee-card">
        <div class="action-card__head d-flex justify-content-between align-items-center">
            <span class="action-card__title">
                <span class="material-icons">assignment_ind</span>
                {{ translate('Assigned_To') }}
            </span>
            @can('lead_update')
                <button type="button" id="lead-assignee-edit-btn" class="panel__edit">{{ translate('Edit') }}</button>
                <button type="button" id="lead-assignee-cancel-btn" class="panel__edit d-none">{{ translate('Cancel') }}</button>
            @endcan
        </div>
        <div class="action-card__body">
            <div id="lead-assignee-view">
                <div class="assignee">
                    <div class="assignee__avatar">{{ $handledByInitials }}</div>
                    <div>
                        <div class="assignee__name">{{ $handledByName ?: '—' }}</div>
                        <div class="assignee__role">{{ translate('Handled_By') }}</div>
                    </div>
                </div>
            </div>
            @can('lead_update')
                <div id="lead-assignee-edit" class="d-none">
                    <form method="POST" action="{{ route('admin.lead.update', $lead->id) }}" class="lead-assignee-form">
                        @csrf
                        @method('PUT')
                        @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                        <label class="form-label small text-muted mb-1" for="lead-assignee-select">{{ translate('Handled_By') }}</label>
                        <select name="handled_by" id="lead-assignee-select" class="form-select form-select-sm js-select mb-2" data-ai-focus="handled_by">
                            <option value="">{{ translate('Select_employee') }}</option>
                            @foreach($employees as $employee)
                                @php
                                    $empName = trim(($employee->first_name ?? '') . ' ' . ($employee->last_name ?? ''));
                                    $empLabel = $empName ?: $employee->email;
                                    $currentAssignee = \Modules\LeadManagement\Entities\Lead::assigneeIsHuman($lead->handled_by ?? null)
                                        ? (string) $lead->handled_by
                                        : '';
                                @endphp
                                <option value="{{ $employee->id }}" {{ (string) old('handled_by', $currentAssignee) === (string) $employee->id ? 'selected' : '' }}>{{ $empLabel }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="ld-btn ld-btn-primary w-100 justify-content-center">
                            <span class="material-icons">save</span>
                            {{ translate('Update') }}
                        </button>
                    </form>
                </div>
            @endcan
        </div>
    </div>

    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER)
        <div class="action-card" id="lead-temporary-provider-card">
            <div class="action-card__head d-flex justify-content-between align-items-center">
                <span class="action-card__title">
                    <span class="material-icons">engineering</span>
                    {{ translate('Temporary_Provider') }}
                </span>
                @can('lead_update')
                    <button type="button" id="lead-temporary-provider-edit-btn" class="panel__edit">{{ translate('Edit') }}</button>
                    <button type="button" id="lead-temporary-provider-cancel-btn" class="panel__edit d-none">{{ translate('Cancel') }}</button>
                @endcan
            </div>
            <div class="action-card__body">
                <p class="text-muted small mb-2">{{ translate('Temporary_provider_discussion_hint') }}</p>
                <div id="lead-temporary-provider-view">
                    @if(!empty($temporaryProvider))
                        <div class="assignee">
                            <div class="assignee__avatar">{{ strtoupper(mb_substr(trim($temporaryProvider->company_name ?? 'P'), 0, 2)) }}</div>
                            <div>
                                <div class="assignee__name">
                                    <a href="{{ route('admin.provider.details', $temporaryProvider->id) }}" @if(!empty($inModal)) target="_top" @endif>
                                        {{ $temporaryProvider->company_name ?? translate('Provider') }}
                                    </a>
                                </div>
                                @if(!empty($temporaryProvider->contact_person_name) || !empty($temporaryProvider->contact_person_phone))
                                    <div class="assignee__role">
                                        {{ $temporaryProvider->contact_person_name ?? '' }}
                                        @if(!empty($temporaryProvider->contact_person_phone))
                                            · {{ $temporaryProvider->contact_person_phone }}
                                        @endif
                                    </div>
                                @endif
                                @if(!empty($temporaryProviderAssignedAt))
                                    <div class="assignee__role">{{ translate('Assigned_on') }} {{ $temporaryProviderAssignedAt->format('d M Y, h:i A') }}</div>
                                @endif
                            </div>
                        </div>
                    @else
                        <p class="text-muted small mb-0">—</p>
                    @endif
                </div>
                @can('lead_update')
                    <div id="lead-temporary-provider-edit" class="d-none">
                        <form method="POST" action="{{ route('admin.lead.temporary-provider.update', $lead->id) }}" class="lead-temporary-provider-form">
                            @csrf
                            @method('PUT')
                            @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                            <label class="form-label small text-muted mb-1" for="lead-temporary-provider-select">{{ translate('Temporary_Provider') }}</label>
                            <select name="temporary_provider_id"
                                    id="lead-temporary-provider-select"
                                    class="form-select form-select-sm mb-2"
                                    data-placeholder="{{ translate('Search_provider_by_name_or_phone') }}"
                                    data-selected="{{ $customerHistoryData['temporary_provider_id'] ?? '' }}">
                                <option value="">{{ translate('Select_Provider') }}</option>
                            </select>
                            <div class="d-flex gap-2">
                                <button type="submit" class="ld-btn ld-btn-primary flex-grow-1 justify-content-center">
                                    <span class="material-icons">save</span>
                                    {{ translate('Update') }}
                                </button>
                                @if(!empty($temporaryProvider))
                                    <button type="button" class="ld-btn ld-btn-outline text-danger border-danger" id="lead-temporary-provider-clear-btn">
                                        {{ translate('Remove') }}
                                    </button>
                                @endif
                            </div>
                        </form>
                    </div>
                @endcan
            </div>
        </div>
    @endif

    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER)
        <div class="action-card" id="lead-hunting-interests-card">
            <div class="action-card__head d-flex justify-content-between align-items-center">
                <span class="action-card__title">
                    <span class="material-icons">how_to_reg</span>
                    {{ translate('Provider_interest') }}
                </span>
                @if($lead->isHuntingPublished())
                    <a href="{{ route('admin.lead.hunting-board.index') }}" class="panel__edit">{{ translate('Board') }}</a>
                @endif
            </div>
            <div class="action-card__body">
                @php $huntingInterests = $huntingInterests ?? collect(); @endphp
                @forelse($huntingInterests as $interest)
                    @php $p = $interest->provider; @endphp
                    <div class="assignee mb-2">
                        <div class="assignee__avatar">{{ strtoupper(mb_substr(trim($p->company_name ?? 'P'), 0, 2)) }}</div>
                        <div>
                            <div class="assignee__name">
                                @if($p)
                                    <a href="{{ route('admin.provider.details', $p->id) }}" @if(!empty($inModal)) target="_top" @endif>{{ $p->company_name ?? translate('Provider') }}</a>
                                @else
                                    {{ translate('Provider') }}
                                @endif
                            </div>
                            <div class="assignee__role">
                                {{ $interest->note ?: translate('Interested') }}
                                · {{ $interest->created_at?->format('d M, h:i A') }}
                            </div>
                            @can('lead_update')
                                @if($p)
                                    <form method="POST" action="{{ route('admin.lead.temporary-provider.update', $lead->id) }}" class="mt-1">
                                        @csrf
                                        @method('PUT')
                                        @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                        <input type="hidden" name="temporary_provider_id" value="{{ $p->id }}">
                                        <button type="submit" class="ld-btn ld-btn-outline ld-btn-sm">{{ translate('Assign_as_temporary_provider') }}</button>
                                    </form>
                                @endif
                            @endcan
                        </div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">{{ translate('No_provider_interest_yet') }}</p>
                @endforelse
            </div>
        </div>
    @endif

    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER)
        <div class="action-card" id="customer-lead-tags-card">
            <div class="action-card__head d-flex justify-content-between align-items-center">
                <span class="action-card__title">
                    <span class="material-icons">local_offer</span>
                    {{ translate('Tags') }}
                </span>
                <span class="d-flex align-items-center gap-1">
                    <button type="button" id="customer-lead-tags-edit-btn" class="panel__edit">{{ translate('Edit') }}</button>
                    <button type="button" id="customer-lead-tags-done-btn" class="panel__edit d-none">{{ translate('Done') }}</button>
                </span>
            </div>
            <div class="action-card__body">
                <div id="customer-lead-tags-pills" class="tag-list mb-1">
                    @foreach($lead->customerLeadTags as $tag)
                        <span class="tag customer-lead-tag-pill" style="background-color: {{ $tag->color ?? '#0d6efd' }};" data-tag-id="{{ $tag->id }}" data-tag-name="{{ $tag->name }}" data-tag-color="{{ $tag->color ?? '#0d6efd' }}">{{ $tag->name }}</span>
                    @endforeach
                </div>
                <div id="customer-lead-tags-edit-block" class="customer-lead-tags-edit-block d-none">
                    <div class="position-relative mb-1">
                        <input type="text" id="customer-lead-tag-autocomplete" class="form-control form-control-sm" placeholder="{{ translate('Type_to_search_or_add_tag') }}" autocomplete="off">
                        <div id="customer-lead-tag-autocomplete-list" class="list-group position-absolute start-0 end-0 mt-1 shadow-sm border rounded overflow-auto d-none" style="max-height:200px;z-index:1050;"></div>
                    </div>
                    <small class="text-muted">{{ translate('Click_a_tag_to_add_or_type_new_and_press_Enter') }}</small>
                </div>
            </div>
        </div>
    @endif

    <div class="action-card lead-card-date {{ !empty($hasPendingFollowup) ? 'action-card--urgent' : '' }}">
        <div class="action-card__head d-flex justify-content-between align-items-center">
            <span class="action-card__title">
                <span class="material-icons">event</span>
                {{ translate('Schedule') }}
            </span>
            <button type="button" class="panel__edit lead-card-edit-btn">{{ translate('Edit') }}</button>
        </div>
        <div class="action-card__body">
            @if(!empty($followupNeedsAttention))
                <div class="schedule-mini__status mb-2">
                    {{ !empty($pendingFollowupIsOverdue) ? translate('Missed_Follow_up') : translate('Follow_up_due') }}
                </div>
            @endif
            <div class="lead-card-view schedule-mini">
                <div class="schedule-mini__item">
                    <span class="schedule-mini__label">{{ translate('Recieved_On') }}</span>
                    <span class="schedule-mini__value">{{ $lead->date_time_of_lead_received?->format('d M Y, h:i A') ?? '—' }}</span>
                </div>
                <div class="schedule-mini__item {{ !empty($followupNeedsAttention) ? 'schedule-mini__item--alert' : '' }}">
                    <span class="schedule-mini__label">{{ translate('Next_Follow_up_Date') }}</span>
                    <span class="schedule-mini__value {{ !empty($followupNeedsAttention) ? (!empty($pendingFollowupIsOverdue) ? 'text-danger' : 'text-warning') : '' }}">
                        {{ $lead->next_followup_at?->format('d M Y, h:i A') ?? '—' }}
                        @if(!empty($followupNeedsAttention))
                            <span class="chip chip--{{ !empty($pendingFollowupIsOverdue) ? 'danger' : 'warning' }} ms-1">{{ !empty($pendingFollowupIsOverdue) ? translate('Missed') : translate('Follow_up_due') }}</span>
                        @endif
                    </span>
                </div>
            </div>
            @if(!empty($hasScheduledFollowup))
                <button type="button"
                        class="ld-btn ld-btn-warning w-100 justify-content-center mt-2"
                        data-bs-toggle="modal"
                        data-bs-target="#addFollowupModal"
                        data-followup-mode="take">
                    <span class="material-icons">event_available</span>
                    {{ translate('Take_Follow_up') }}
                </button>
            @endif
            <div class="lead-card-edit d-none">
                <form method="POST" action="{{ route('admin.lead.update', $lead->id) }}" class="lead-card-form">
                    @csrf
                    @method('PUT')
                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                    <div class="mb-2">
                        <label class="form-label small mb-1">{{ translate('Recieved_On') }}</label>
                        <input type="datetime-local" name="date_time_of_lead_received" class="form-control form-control-sm" value="{{ old('date_time_of_lead_received', $lead->date_time_of_lead_received?->format('Y-m-d\TH:i')) }}">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-1">{{ translate('Followup_On') }}</label>
                        <input type="datetime-local"
                               name="next_followup_at"
                               data-ai-focus="next_followup_at"
                               class="form-control form-control-sm js-followup-future-only"
                               min="{{ $followupScheduleMinAt ?? now()->format('Y-m-d\TH:i') }}"
                               value="{{ old('next_followup_at', $lead->next_followup_at?->format('Y-m-d\TH:i')) }}"
                               @if(!empty($leadOpenStatus)) required @endif>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn--secondary btn-sm lead-card-cancel">{{ translate('Cancel') }}</button>
                        <button type="submit" class="btn btn--primary btn-sm">{{ translate('Update') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</aside>
