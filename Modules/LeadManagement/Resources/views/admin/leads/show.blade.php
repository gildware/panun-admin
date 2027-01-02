@extends(isset($inModal) && $inModal ? 'leadmanagement::admin.leads.layout-modal' : 'adminmodule::layouts.new-master')

@section('title', translate('Lead_Details'))

@section('content')
    <div class="{{ isset($inModal) && $inModal ? '' : 'main-content' }}">
        <div class="{{ isset($inModal) && $inModal ? '' : 'container-fluid' }}">
        @php
            $leadTypeColorClass = match (($lead->lead_type ?? null)) {
                \Modules\LeadManagement\Entities\Lead::TYPE_INVALID => 'bg-danger',
                \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER => 'bg-success',
                \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER => 'bg-primary',
                \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER => 'bg-info',
                default => 'bg-warning',
            };

            $createdBooking = session('created_booking');
            $createdBookingId = (is_array($createdBooking) && !empty($createdBooking['id'])) ? $createdBooking['id'] : null;
            $createdBookingReadableId = (is_array($createdBooking) && !empty($createdBooking['readable_id'])) ? $createdBooking['readable_id'] : null;
            $createdBookingDetailsUrl = $createdBookingId ? route('admin.booking.details', [$createdBookingId, 'web_page' => 'details']) : null;

            $currentProviderStatusId = ($typeHistory && is_array($typeHistory->data ?? null))
                ? ($typeHistory->data['provider_lead_status_id'] ?? '')
                : '';
            $currentCustomerStatusId = ($typeHistory && is_array($typeHistory->data ?? null))
                ? ($typeHistory->data['customer_lead_status_id'] ?? '')
                : '';
            $currentCustomerStatus = $customerLeadStatuses->firstWhere('id', $currentCustomerStatusId);
            $isPendingCustomerStatus = !$currentCustomerStatus || $currentCustomerStatus->base_type === 'pending';
            $isBookedCustomerStatus = $currentCustomerStatus && in_array($currentCustomerStatus->base_type, ['booked', 'completed'], true);
            $followupScheduleMinAt = now()->format('Y-m-d\TH:i');
            $hasProviderData = $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER
                && isset($typeHistoryDisplay['basic'], $typeHistoryDisplay['service']);
            $hasCustomerData = $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER
                && $typeHistory && !empty($typeHistoryDisplay);

            $leadNameForDisplay = trim((string) ($lead->name ?? ''));
            $leadInitials = '—';
            if ($leadNameForDisplay !== '') {
                $parts = preg_split('/\s+/', $leadNameForDisplay);
                $leadInitials = strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
            } elseif (!empty($lead->phone_number)) {
                $leadInitials = mb_substr(preg_replace('/\D/', '', $lead->phone_number), -2);
            }

            $pipelineSteps = [];
            $pipelineCurrentIndex = 0;
            if ($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER) {
                $pipelineOrder = ['pending', 'booked', 'completed'];
                $seen = [];
                foreach ($pipelineOrder as $baseType) {
                    $status = $customerLeadStatuses->firstWhere('base_type', $baseType);
                    if ($status) {
                        $pipelineSteps[] = ['label' => $status->name, 'base_type' => $baseType];
                        $seen[$baseType] = true;
                    }
                }
                foreach ($customerLeadStatuses as $status) {
                    if (!isset($seen[$status->base_type ?? ''])) {
                        $pipelineSteps[] = ['label' => $status->name, 'base_type' => $status->base_type ?? 'pending'];
                    }
                }
                if ($currentCustomerStatus) {
                    foreach ($pipelineSteps as $i => $step) {
                        if (($step['base_type'] ?? '') === ($currentCustomerStatus->base_type ?? '')) {
                            $pipelineCurrentIndex = $i;
                            break;
                        }
                    }
                }
            } elseif ($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER) {
                $pipelineOrder = ['pending', 'booked', 'completed'];
                $seen = [];
                foreach ($pipelineOrder as $baseType) {
                    $status = $providerLeadStatuses->firstWhere('base_type', $baseType);
                    if ($status) {
                        $pipelineSteps[] = ['label' => $status->name, 'base_type' => $baseType];
                        $seen[$baseType] = true;
                    }
                }
                foreach ($providerLeadStatuses as $status) {
                    if (!isset($seen[$status->base_type ?? ''])) {
                        $pipelineSteps[] = ['label' => $status->name, 'base_type' => $status->base_type ?? 'pending'];
                    }
                }
                $currentProviderStatus = $providerLeadStatuses->firstWhere('id', $currentProviderStatusId);
                if ($currentProviderStatus) {
                    foreach ($pipelineSteps as $i => $step) {
                        if (($step['base_type'] ?? '') === ($currentProviderStatus->base_type ?? '')) {
                            $pipelineCurrentIndex = $i;
                            break;
                        }
                    }
                }
            }

            $commentParser = app(\Modules\ChattingModule\Services\StaffChatMessageParser::class);
            $sortedComments = $lead->comments->sort(function ($a, $b) {
                if ((bool) $a->is_pinned !== (bool) $b->is_pinned) {
                    return (bool) $b->is_pinned <=> (bool) $a->is_pinned;
                }
                if ($a->is_pinned && $b->is_pinned) {
                    return ($b->pinned_at ?? $b->created_at) <=> ($a->pinned_at ?? $a->created_at);
                }
                return $a->created_at <=> $b->created_at;
            })->values();

            $activityFollowupCount = $lead->followups->count();
            $activityChangeCount = isset($changeLogs) ? $changeLogs->sum(fn ($log) => max(1, count($log->changes ?? []))) : 0;
            $activityCommentCount = $sortedComments->count();

            $callFollowups = $lead->followups->filter(
                fn ($followup) => $followup->contact_channel === \Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_CALL
            );
            $superfoneCalls = \Modules\LeadManagement\Entities\SuperfoneCall::query()
                ->with('provider:id,company_name,contact_person_name')
                ->where('lead_id', $lead->id)
                ->orderByDesc('started_at')
                ->get();
            $superfoneByFollowup = $superfoneCalls->filter(fn ($call) => $call->lead_followup_id)->keyBy('lead_followup_id');
            $callLogs = collect();
            if ($lead->hasInitialCallRecording()) {
                $callLogs->push([
                    'type' => 'initial',
                    'called_party_type' => \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_CUSTOMER,
                    'called_number' => $lead->phone_number,
                    'called_name' => $lead->name,
                    'called_at' => $lead->created_at,
                    'remarks' => translate('Initial_call_recording'),
                ]);
            }
            foreach ($callFollowups as $callFollowup) {
                $superfone = $superfoneByFollowup->get($callFollowup->id);
                $conferenceProviderIds = $callFollowup->isConferenceCall()
                    ? collect($callFollowup->conferenceParticipantList())->where('type', 'provider')->pluck('id')->filter()->values()->all()
                    : [];
                $callLogs->push([
                    'type' => 'followup',
                    'called_party_type' => $callFollowup->called_party_type ?: \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_CUSTOMER,
                    'called_number' => $callFollowup->called_number ?: $lead->phone_number,
                    'called_name' => $callFollowup->called_name ?: $lead->name,
                    'called_at' => $superfone?->started_at ?? $callFollowup->followup_at ?? $callFollowup->created_at,
                    'remarks' => $callFollowup->remarks,
                    'provider_id' => $callFollowup->called_provider_id ?: ($superfone?->provider_id ? (string) $superfone->provider_id : null),
                    'provider_ids' => $conferenceProviderIds,
                    'followup' => $callFollowup,
                    'superfone' => $superfone,
                ]);
            }
            $loggedFollowupIds = $callFollowups->pluck('id')->all();
            foreach ($superfoneCalls as $superfone) {
                if ($superfone->lead_followup_id && in_array($superfone->lead_followup_id, $loggedFollowupIds, true)) {
                    continue;
                }
                $callLogs->push([
                    'type' => 'superfone',
                    'called_party_type' => $superfone->called_party_type ?: \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_CUSTOMER,
                    'called_number' => $superfone->customer_phone ?: $lead->phone_number,
                    'called_name' => $superfone->provider?->company_name ?: $lead->name,
                    'called_at' => $superfone->started_at ?? $superfone->created_at,
                    'remarks' => trim('Superfone '.strtolower((string) $superfone->direction).' call'),
                    'provider_id' => $superfone->provider_id ? (string) $superfone->provider_id : null,
                    'superfone' => $superfone,
                ]);
            }
            $callLogs = $callLogs->sortByDesc(fn ($log) => $log['called_at']?->timestamp ?? 0)->values();
            $activityCallCount = $callLogs->count();

            $activityTotalCount = $activityFollowupCount + $activityChangeCount + $activityCommentCount + $activityCallCount + (!empty($hasScheduledFollowup) ? 1 : 0);

            $handledByUser = null;
            if (!empty($lead->handled_by)) {
                $handledByUser = $employees->firstWhere('id', $lead->handled_by);
            }
            $handledByInitials = '—';
            if ($handledByUser) {
                $hbName = trim(($handledByUser->first_name ?? '') . ' ' . ($handledByUser->last_name ?? ''));
                if ($hbName !== '') {
                    $hbParts = preg_split('/\s+/', $hbName);
                    $handledByInitials = strtoupper(mb_substr($hbParts[0], 0, 1) . (isset($hbParts[1]) ? mb_substr($hbParts[1], 0, 1) : ''));
                }
            }
        @endphp

        @if($lead->trashed())
            @php
                $deletedByUser = $lead->deletedByUser;
                $deletedByName = trim((string) (($deletedByUser->first_name ?? '').' '.($deletedByUser->last_name ?? '')));
                if ($deletedByName === '' && $deletedByUser) {
                    $deletedByName = (string) ($deletedByUser->email ?: $deletedByUser->phone);
                }
                $deletionTypeLabel = \Modules\LeadManagement\Entities\Lead::deletionReasonTypes()[$lead->deletion_reason_type] ?? null;
                $linkedProvider = $lead->deletionLinkedProvider;
                $linkedLead = $lead->deletionLinkedLead;
                $linkedBooking = $lead->deletionLinkedBooking;
            @endphp
            <div class="alert alert-warning mb-3">
                <div class="fw-medium mb-1">{{ translate('This_lead_is_deleted') }}</div>
                @if($deletionTypeLabel)
                    <div>{{ translate('Deletion_reason_type') }}: {{ translate($deletionTypeLabel) }}</div>
                @endif
                <div>{{ translate('Deletion_reason') }}: {{ $lead->deletion_reason ?: '—' }}</div>
                @if($linkedProvider || $linkedLead || $linkedBooking)
                    <div class="mt-1">
                        <span class="fw-medium">{{ translate('Attached_proof') }}:</span>
                        @if($linkedProvider)
                            <a href="{{ route('admin.provider.details', [$linkedProvider->id, 'web_page' => 'overview']) }}" class="ms-1" @if(!empty($inModal)) target="_top" @endif>
                                {{ $linkedProvider->company_name ?: ($linkedProvider->contact_person_name ?: translate('Provider')) }}
                            </a>
                        @endif
                        @if($linkedLead)
                            <a href="{{ route('admin.lead.show', $linkedLead->id) }}" class="ms-1" @if(!empty($inModal)) target="_top" @endif>
                                #{{ $linkedLead->id }} — {{ $linkedLead->name ?: '—' }}
                            </a>
                        @endif
                        @if($linkedBooking)
                            <a href="{{ route('admin.booking.details', [$linkedBooking->id, 'web_page' => 'details']) }}" class="ms-1" @if(!empty($inModal)) target="_top" @endif>
                                {{ $linkedBooking->readable_id ?: $linkedBooking->id }}
                            </a>
                        @endif
                    </div>
                @endif
                <div class="small text-muted mt-1">
                    {{ translate('Deleted_by') }}: {{ $deletedByName !== '' ? $deletedByName : '—' }}
                    · {{ translate('Deleted_at') }}: {{ optional($lead->deleted_at)->format('d M Y H:i') }}
                </div>
                <a href="{{ route('admin.lead.deleted') }}" class="btn btn-sm btn--secondary mt-2">{{ translate('Back_to_deleted_leads') }}</a>
            </div>
        @endif

        @if($createdBookingId)
            <div class="alert alert-success d-flex justify-content-between align-items-center mb-3">
                <div>
                    {{ translate('Booking_has_been_created_for_this_lead') }}
                    @if(!empty($createdBookingReadableId))
                        ({{ translate('Booking_ID') }}: {{ $createdBookingReadableId }})
                    @endif
                </div>
                <a href="{{ $createdBookingDetailsUrl }}" class="btn btn-sm btn--primary" data-turbo="false" @if(!empty($inModal)) target="_top" @endif>
                    {{ translate('View_Booking_Details') }}
                </a>
            </div>

            <script>
                $(document).ready(function () {
                    try {
                        const bookingDetailsUrl = @json($createdBookingDetailsUrl);
                            Swal.fire({
                            title: @json(translate('Success')),
                            text: @json(translate('Booking_has_been_created_for_this_lead')),
                            icon: 'success',
                            showCancelButton: true,
                            confirmButtonText: @json(translate('View_Booking_Details')),
                            cancelButtonText: @json(translate('Close')),
                        }).then((result) => {
                            if (result.isConfirmed && bookingDetailsUrl) {
                                @if(!empty($inModal))
                                window.top.location.href = bookingDetailsUrl;
                                @else
                                window.location.href = bookingDetailsUrl;
                                @endif
                            }
                        });
                    } catch (e) {
                        // Fallback: keep the inline success alert.
                    }
                });
            </script>
        @endif
        
            <div class="row">
                <div class="col-12 lead-detail-v2">
                    <div class="lead-detail-v2__wrap">
                        @include('leadmanagement::admin.leads.partials._show-redesign-hero')
                        @include('leadmanagement::admin.leads.partials._show-redesign-pipeline')
                        @include('leadmanagement::admin.leads.partials._show-redesign-quick-actions')

                        <div class="lead-grid">
                            <div class="lead-primary">
                                @if(!empty($leadProgress))
                                    @include('leadmanagement::admin.leads.progress._panel')
                                @endif
                                @include('leadmanagement::admin.leads.partials._show-redesign-main')
                            </div>
                            <div class="lead-aside">
                                @include('leadmanagement::admin.leads.partials._show-redesign-ai')
                                @include('leadmanagement::admin.leads.partials._show-redesign-sidebar')
                            </div>
                        </div>

                        @include('leadmanagement::admin.leads.partials._show-redesign-activity')
                    </div>
                </div>
            </div>

                    <div class="modal fade" id="leadHuntingUnpublishModal" tabindex="-1" aria-labelledby="leadHuntingUnpublishModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <form method="POST" action="{{ route('admin.lead.hunting.unpublish', $lead->id) }}">
                                    @csrf
                                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                    <div class="modal-header border-0">
                                        <h5 class="modal-title" id="leadHuntingUnpublishModalLabel">{{ translate('Unpublish_from_board') }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                    </div>
                                    <div class="modal-body pt-0">
                                        <p class="text-muted small">{{ translate('Unpublish_from_board_help') }}</p>
                                        <div class="mb-3">
                                            <label class="form-label" for="hunting_unpublish_reason">{{ translate('Reason') }}</label>
                                            <select name="hunting_unpublish_reason" id="hunting_unpublish_reason" class="form-select js-select" required>
                                                <option value="found_provider">{{ translate('Found_provider') }}</option>
                                                <option value="cancelled">{{ translate('Cancelled') }}</option>
                                            </select>
                                        </div>
                                        <div class="mb-0">
                                            <label class="form-label" for="hunting_unpublish_notes">{{ translate('Notes') }}</label>
                                            <textarea name="hunting_unpublish_notes" id="hunting_unpublish_notes" class="form-control" rows="3" maxlength="1000"></textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0">
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Keep_hunting') }}</button>
                                        <button type="submit" class="btn btn--primary">{{ translate('Unpublish_from_board') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="leadNonResponsiveModal" tabindex="-1" aria-labelledby="leadNonResponsiveModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title" id="leadNonResponsiveModalLabel">{{ translate('Mark_as_Non_Responsive') }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST" action="{{ route('admin.lead.non-responsive.mark', $lead->id) }}">
                                    @csrf
                                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                    <input type="hidden" name="mark_non_responsive" value="1">
                                    <div class="modal-body pt-0">
                                        <p class="text-muted small">{{ translate('Unknown_non_responsive_help') }}</p>
                                        @php
                                            $nrStrict = !empty($leadProgress) && $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && config('leadmanagement.progress.strict_close', true);
                                            $nrMin = (int) config('leadmanagement.progress.min_customer_attempts', 3);
                                            $nrCount = $nrStrict ? $leadProgress['facts']['customer_attempts'] : 0;
                                        @endphp
                                        @if($nrStrict)
                                            <div class="alert {{ $nrCount >= $nrMin ? 'alert-success' : 'alert-danger' }} py-2 small">
                                                Customer contact attempts: {{ $nrCount }} of {{ $nrMin }} required.
                                            </div>
                                        @endif
                                        <div class="mb-0">
                                            <label class="form-label" for="non_responsive_remarks">{{ translate('Remarks') }}</label>
                                            <textarea name="non_responsive_remarks" id="non_responsive_remarks" class="form-control" rows="3" maxlength="1000" @if($nrStrict) required minlength="20" placeholder="Explain what was tried (at least 20 characters)" @endif>{{ old('non_responsive_remarks') }}</textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                        <button type="submit" class="btn btn-secondary" @disabled($nrStrict && $nrCount < $nrMin)>{{ translate('Mark_as_Non_Responsive') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    @if($lead->lead_type !== \Modules\LeadManagement\Entities\Lead::TYPE_UNKNOWN)
                        @php
                            $revertLossItems = [
                                translate('Revert_loss_active_type'),
                                translate('Revert_loss_type_panel'),
                            ];
                            if (!empty($lead->lead_temperature)) {
                                $revertLossItems[] = translate('Revert_loss_temperature');
                            }
                            if ($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && $lead->isHuntingPublished()) {
                                $revertLossItems[] = translate('Revert_loss_hunting');
                            }
                            if ($lead->isNonResponsive()) {
                                $revertLossItems[] = translate('Revert_loss_non_responsive');
                            }
                            $revertKeepItems = [
                                translate('Revert_keep_core'),
                                translate('Revert_keep_type_details'),
                                translate('Revert_keep_activity'),
                            ];
                        @endphp
                        <div class="modal fade" id="leadRevertUnknownModal" tabindex="-1" aria-labelledby="leadRevertUnknownModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header border-0">
                                        <h5 class="modal-title" id="leadRevertUnknownModalLabel">{{ translate('Revert_to_Unknown') }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                    </div>
                                    <form method="POST" action="{{ route('admin.lead.type.update', $lead->id) }}">
                                        @csrf
                                        @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                        <input type="hidden" name="lead_type" value="unknown">
                                        <div class="modal-body pt-0">
                                            <p class="text-muted small mb-3">{{ translate('Revert_to_Unknown_help') }}</p>

                                            <div class="alert alert-warning py-2 px-3 mb-3">
                                                <strong class="d-block mb-1">{{ translate('What_will_be_lost') }}</strong>
                                                <ul class="mb-0 ps-3 small">
                                                    @foreach($revertLossItems as $item)
                                                        <li>{{ $item }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>

                                            <div class="alert alert-success py-2 px-3 mb-3">
                                                <strong class="d-block mb-1">{{ translate('What_will_be_kept') }}</strong>
                                                <ul class="mb-0 ps-3 small">
                                                    @foreach($revertKeepItems as $item)
                                                        <li>{{ $item }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>

                                            <div class="mb-0">
                                                <label class="form-label" for="revert_reason">{{ translate('Revert_reason') }} *</label>
                                                <textarea name="revert_reason"
                                                          id="revert_reason"
                                                          class="form-control @error('revert_reason') is-invalid @enderror"
                                                          rows="3"
                                                          maxlength="1000"
                                                          required
                                                          placeholder="{{ translate('Enter_revert_reason') }}">{{ old('revert_reason') }}</textarea>
                                                @error('revert_reason')
                                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                        <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                            <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                            <button type="submit" class="btn btn-warning">{{ translate('Revert_to_Unknown') }}</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="modal fade" id="leadInvalidModal" tabindex="-1" aria-labelledby="leadInvalidModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title" id="leadInvalidModalLabel">{{ translate('Mark_as_Invalid_Lead') }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST" action="{{ route('admin.lead.type.update', $lead->id) }}">
                                    @csrf
                                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                    <input type="hidden" name="lead_type" value="invalid">
                                    <div class="modal-body pt-0">
                                        @if(app(\Modules\LeadManagement\Services\LeadProgressService::class)->phoneCannotBeContacted($lead->phone_number))
                                            <div class="alert alert-warning py-2 px-3 mb-3">
                                                This number is not a valid phone. Mark the lead Invalid with reason Invalid Number. Contact proof is not required.
                                            </div>
                                        @endif
                                        @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                            'selectId' => 'lead-invalid-reason',
                                            'reasons' => $invalidReasons,
                                            'reasonField' => 'invalid_reason_id',
                                            'optionField' => 'invalid_reason_option_id',
                                            'selectedReasonId' => old('invalid_reason_id', $invalidTypeEditData['invalid_reason_id'] ?? ''),
                                            'selectedOptionId' => old('invalid_reason_option_id', $invalidTypeEditData['invalid_reason_option_id'] ?? ''),
                                            'dropdownParent' => '#leadInvalidModal',
                                        ])
                                        <div class="mb-3">
                                            @include('leadmanagement::admin.leads.partials._area-select', [
                                                'areaSelectId' => 'invalid-area-select',
                                                'areaSelected' => old('area_id', $invalidTypeEditData['area_id'] ?? ''),
                                            ])
                                        </div>
                                        <div class="mb-0">
                                            <label class="form-label">{{ translate('Remarks') }}</label>
                                            <textarea name="invalid_remarks" class="form-control" rows="3" minlength="20" required placeholder="Explain why this lead is invalid (at least 20 characters)">{{ old('invalid_remarks', $invalidTypeEditData['invalid_remarks'] ?? '') }}</textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                        <button type="button"
                                                class="btn btn--secondary"
                                                data-bs-dismiss="modal">
                                            {{ translate('Cancel') }}
                                        </button>
                                        <button type="submit" class="btn btn-danger">
                                            {{ translate('Mark_as_Invalid_Lead') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="leadFutureProviderModal" tabindex="-1" aria-labelledby="leadFutureProviderModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title" id="leadFutureProviderModalLabel">{{ translate('Mark_as_Future_Provider_Lead') }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST" action="{{ route('admin.lead.type.update', $lead->id) }}">
                                    @csrf
                                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                    <input type="hidden" name="lead_type" value="future_provider">
                                    <div class="modal-body pt-0">
                                        <p class="text-muted small">{{ translate('Future_provider_help') }}</p>
                                        @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                            'selectId' => 'lead-future-provider-reason',
                                            'reasons' => $futureProviderReasons,
                                            'reasonField' => 'future_provider_reason_id',
                                            'optionField' => 'future_provider_reason_option_id',
                                            'selectedReasonId' => old('future_provider_reason_id', $futureProviderTypeEditData['future_provider_reason_id'] ?? ''),
                                            'selectedOptionId' => old('future_provider_reason_option_id', $futureProviderTypeEditData['future_provider_reason_option_id'] ?? ''),
                                        ])
                                        <div class="mb-3">
                                            @include('leadmanagement::admin.leads.partials._area-select', [
                                                'areaSelectId' => 'future-provider-area-select',
                                                'areaSelected' => old('area_id', $futureProviderTypeEditData['area_id'] ?? ''),
                                            ])
                                        </div>
                                        <div class="mb-0">
                                            <label class="form-label">{{ translate('Remarks') }}</label>
                                            <textarea name="future_provider_remarks" class="form-control" rows="3">{{ old('future_provider_remarks', $futureProviderTypeEditData['future_provider_remarks'] ?? '') }}</textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                        <button type="submit" class="btn btn-secondary">{{ translate('Mark_as_Future_Provider_Lead') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="leadFutureCustomerModal" tabindex="-1" aria-labelledby="leadFutureCustomerModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title" id="leadFutureCustomerModalLabel">{{ translate('Mark_as_Future_Customer_Lead') }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST" action="{{ route('admin.lead.type.update', $lead->id) }}">
                                    @csrf
                                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                    <input type="hidden" name="lead_type" value="future_customer">
                                    <div class="modal-body pt-0">
                                        @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                            'selectId' => 'lead-future-customer-reason',
                                            'selectClass' => 'form-select',
                                            'marginClass' => 'mb-3',
                                            'allowCustomOption' => true,
                                            'selectedReasonId' => old('future_customer_reason_id', $futureCustomerTypeEditData['future_customer_reason_id'] ?? ''),
                                            'selectedOptionId' => old('future_customer_reason_option_id', $futureCustomerTypeEditData['future_customer_reason_option_id'] ?? ''),
                                        ])
                                        <div class="mb-3">
                                            <label class="form-label">{{ translate('Remarks') }}</label>
                                            <textarea name="future_customer_remarks" class="form-control" rows="3" minlength="20" required>{{ old('future_customer_remarks', $futureCustomerTypeEditData['future_customer_remarks'] ?? '') }}</textarea>
                                        </div>
                                        <div class="mb-0">
                                            <label class="form-label">Follow-up date</label>
                                            <input type="datetime-local" name="next_followup_at" class="form-control" required value="{{ old('next_followup_at', $lead->next_followup_at?->format('Y-m-d\\TH:i')) }}">
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                        <button type="button"
                                                class="btn btn--secondary"
                                                data-bs-dismiss="modal">
                                            {{ translate('Cancel') }}
                                        </button>
                                        <button type="submit" class="btn btn-info text-white">
                                            {{ translate('Mark_as_Future_Customer_Lead') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    @php
                        $customerEditData = !empty($customerTypeEditData) && is_array($customerTypeEditData)
                            ? $customerTypeEditData
                            : (($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && $typeHistory && is_array($typeHistory->data ?? null)) ? $typeHistory->data : []);
                        $estAt = $customerEditData['estimated_service_at'] ?? null;
                        if ($estAt && is_string($estAt)) {
                            try {
                                $estAt = \Carbon\Carbon::parse($estAt)->format('Y-m-d\TH:i');
                            } catch (\Throwable $e) {
                                $estAt = null;
                            }
                        }
                    @endphp
                    <div class="modal fade" id="leadCustomerModal" tabindex="-1" aria-labelledby="leadCustomerModalLabel" aria-hidden="true"
                         data-edit-zone="{{ $customerEditData['zone_id'] ?? '' }}"
                         data-edit-category="{{ $customerEditData['service_category'] ?? '' }}"
                         data-edit-subcategory="{{ $customerEditData['service_subcategory'] ?? '' }}"
                         data-edit-service="{{ $customerEditData['service_name'] ?? '' }}"
                         data-edit-variant="{{ $customerEditData['variant_key'] ?? '' }}">
                        <div class="modal-dialog modal-dialog-centered modal-lg">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title" id="leadCustomerModalLabel">
                                        {{ $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER ? translate('Edit_Customer_Lead') : translate('Mark_as_Customer_Lead') }}
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST" action="{{ route('admin.lead.type.update', $lead->id) }}">
                                    @csrf
                                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                    <input type="hidden" name="lead_type" value="customer">
                                    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER)
                                        <input type="hidden" name="update_customer" value="1">
                                    @endif
                                    <div class="modal-body pt-0">
                                        <div class="row g-3">
                                            @if(!empty($customerJobStory))
                                                <div class="col-12">
                                                    <p class="text-muted small mb-0">AI read the call, chat, booking, or remarks on this lead and filled what it could. Change any field that looks wrong before you save.</p>
                                                </div>
                                            @endif
                                            <div class="col-md-6">
                                                @include('leadmanagement::admin.leads.partials._lead-temperature-select', [
                                                    'selected' => $lead->lead_temperature ?: ($customerEditData['lead_temperature'] ?? ''),
                                                ])
                                            </div>
                                            @if($lead->lead_type !== \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER)
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Customer_Lead_Status') }}</label>
                                                <select name="customer_lead_status_id" class="form-select js-select">
                                                    <option value="">{{ translate('Select_Status') }}</option>
                                                    @foreach($customerLeadStatuses as $status)
                                                        @continue(\Modules\LeadManagement\Entities\CustomerLeadStatus::isBookedBaseType($status->base_type ?? null))
                                                        <option value="{{ $status->id }}"
                                                                data-base-type="{{ $status->base_type ?? 'pending' }}"
                                                                {{ ($customerEditData['customer_lead_status_id'] ?? '') == $status->id ? 'selected' : '' }}>{{ $status->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 js-lead-cancel-fields d-none">
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                            'selectId' => 'lead-customer-mark-cancel-reason',
                                                            'marginClass' => 'mb-0',
                                                            'reasons' => $cancellationReasons,
                                                            'reasonField' => 'cancellation_reason_id',
                                                            'optionField' => 'cancellation_reason_option_id',
                                                            'reasonLabel' => translate('Customer_cancellation_reasons'),
                                                            'selectedReasonId' => $customerEditData['cancellation_reason_id'] ?? '',
                                                            'selectedOptionId' => $customerEditData['cancellation_reason_option_id'] ?? '',
                                                        ])
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">{{ translate('Remarks') }} ({{ translate('Optional') }})</label>
                                                        <textarea name="cancellation_remarks" class="form-control" rows="2" placeholder="{{ translate('Enter_cancellation_remarks') }}" disabled>{{ $customerEditData['cancellation_remarks'] ?? '' }}</textarea>
                                                    </div>
                                                </div>
                                            </div>
                                            @endif
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Zone') }}</label>
                                                <select name="zone_id" id="lead-zone-select" class="form-control zone-tree-select" data-ai-focus="zone_id">
                                                    <option value="">{{ translate('Select_Zone') }}</option>
                                                    @include('zonemanagement::admin.partials._zone-select-options', [
                                                        'zoneTreeOptions' => $zoneTreeOptions,
                                                        'selected' => $customerEditData['zone_id'] ?? '',
                                                    ])
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                @include('leadmanagement::admin.leads.partials._area-select', [
                                                    'areaSelectId' => 'lead-area-select',
                                                    'areaSelected' => $customerEditData['area_id'] ?? '',
                                                    'areaZoneId' => $customerEditData['zone_id'] ?? '',
                                                    'areaZoneScoped' => true,
                                                ])
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Category') }}</label>
                                                <select name="service_category" id="lead-category-select" class="form-control js-select js-select-manual" data-ai-focus="service_category" disabled>
                                                    <option value="">{{ translate('Select_Category') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Sub_Category') }}</label>
                                                <select name="service_subcategory" id="lead-subcategory-select" class="form-control js-select js-select-manual" data-ai-focus="service_subcategory" disabled>
                                                    <option value="">{{ translate('Select_Sub_Category') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Service') }} ({{ translate('optional') }})</label>
                                                <select name="service_name" id="lead-service-select" class="form-control js-select js-select-manual" disabled>
                                                    <option value="">{{ translate('Select_Service_or_leave_for_custom') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Select_Service_Variant') }}</label>
                                                <select name="variant_key" id="lead-variant-select" class="form-control js-select js-select-manual" disabled>
                                                    <option value="">{{ translate('Select_Service_Variant') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Estimated_Date_Time_of_Service') }}</label>
                                                <input type="datetime-local" name="estimated_service_at" class="form-control" data-ai-focus="estimated_service_at" value="{{ $estAt }}">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Estimated_Service_Value') }} ({{ translate('optional') }})</label>
                                                <input type="number" name="estimated_service_value" class="form-control" min="0" step="0.01"
                                                       value="{{ isset($customerEditData['estimated_service_value']) && is_numeric($customerEditData['estimated_service_value']) ? $customerEditData['estimated_service_value'] : '' }}"
                                                       placeholder="{{ translate('Estimated_job_value_for_providers') }}">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Urgency') }}</label>
                                                <select name="urgency" class="form-control js-select">
                                                    <option value="">{{ translate('Select_Urgency') }}</option>
                                                    @foreach(\Modules\LeadManagement\Support\LeadProgressCatalog::URGENCY as $value => $label)
                                                        <option value="{{ $value }}" {{ ($customerSuggestedUrgency ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">{{ translate('Service_Additional_Details_(Optional)') }}</label>
                                                <textarea name="service_description" class="form-control" rows="3" data-ai-focus="service_description" placeholder="{{ translate('Add_any_extra_information_or_requirements_for_this_service') }}">{{ $customerEditData['service_description'] ?? '' }}</textarea>
                                            </div>
                                            @if(($lead->hunting_status ?? \Modules\LeadManagement\Entities\Lead::HUNTING_OFF) === \Modules\LeadManagement\Entities\Lead::HUNTING_OFF)
                                                <div class="col-12">
                                                    <div class="border rounded p-3 bg-light">
                                                        <div class="small text-muted mb-2">
                                                            <span class="material-icons align-middle me-1" style="font-size: 16px;">travel_explore</span>
                                                            {{ translate('Auto_hunting_on_save_help') }}
                                                        </div>
                                                        <div class="form-check mb-0">
                                                            <input class="form-check-input border-secondary" type="checkbox" name="skip_auto_hunting" value="1" id="lead-skip-auto-hunting" style="border-color: #64748b;">
                                                            <label class="form-check-label small fw-medium text-dark" for="lead-skip-auto-hunting">
                                                                {{ translate('Skip_auto_hunting_label') }}
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                        <button type="button"
                                                class="btn btn--secondary"
                                                data-bs-dismiss="modal">
                                            {{ translate('Cancel') }}
                                        </button>
                                        <button type="submit" class="btn btn-success">
                                            {{ $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER ? translate('Update') : translate('Mark_as_Customer_Lead') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    @php
                        $providerEditData = !empty($providerTypeEditData) && is_array($providerTypeEditData)
                            ? $providerTypeEditData
                            : (($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER && $typeHistory && is_array($typeHistory->data ?? null)) ? $typeHistory->data : []);
                        $providerZoneIdsForEdit = [];
                        if (!empty($providerEditData['zone_ids']) && is_array($providerEditData['zone_ids'])) {
                            $providerZoneIdsForEdit = array_values(array_filter(array_map('strval', $providerEditData['zone_ids'])));
                        } elseif (!empty($providerEditData['zone_id'])) {
                            $providerZoneIdsForEdit = [(string) $providerEditData['zone_id']];
                        }
                    @endphp
                    <div class="modal fade" id="leadProviderModal" tabindex="-1" aria-labelledby="leadProviderModalLabel" aria-hidden="true"
                         data-edit-zone-ids='@json($providerZoneIdsForEdit)'
                         data-edit-category="{{ $providerEditData['provider_service_category'] ?? '' }}"
                         data-edit-subcategory="{{ $providerEditData['provider_service_subcategory'] ?? '' }}">
                        <div class="modal-dialog modal-dialog-centered modal-lg">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title" id="leadProviderModalLabel">
                                        {{ $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER ? translate('Edit_Provider_Lead') : translate('Mark_as_Provider_Lead') }}
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST" action="{{ route('admin.lead.type.update', $lead->id) }}">
                                    @csrf
                                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                                    <input type="hidden" name="lead_type" value="provider">
                                    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER)
                                        <input type="hidden" name="update_provider" value="1">
                                    @endif
                                    <div class="modal-body pt-0">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                @include('leadmanagement::admin.leads.partials._lead-temperature-select', [
                                                    'selected' => $lead->lead_temperature ?: ($providerEditData['lead_temperature'] ?? ''),
                                                ])
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('District') }}</label>
                                                <select name="district_id" class="form-select js-select">
                                                    <option value="">{{ translate('Select_District') }}</option>
                                                    @foreach($districts as $district)
                                                        <option value="{{ $district->id }}" {{ ($providerEditData['district_id'] ?? '') == $district->id ? 'selected' : '' }}>{{ $district->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            @if($lead->lead_type !== \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER)
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Provider_Lead_Status') }}</label>
                                                <select name="provider_lead_status_id" class="form-select js-select">
                                                    <option value="">{{ translate('Select_Status') }}</option>
                                                    @foreach($providerLeadStatuses as $status)
                                                        <option value="{{ $status->id }}"
                                                                data-base-type="{{ $status->base_type ?? 'pending' }}"
                                                                {{ ($providerEditData['provider_lead_status_id'] ?? '') == $status->id ? 'selected' : '' }}>{{ $status->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 js-lead-cancel-fields d-none">
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                            'selectId' => 'lead-provider-mark-cancel-reason',
                                                            'marginClass' => 'mb-0',
                                                            'reasons' => $providerCancellationReasons,
                                                            'reasonField' => 'provider_cancellation_reason_id',
                                                            'optionField' => 'provider_cancellation_reason_option_id',
                                                            'reasonLabel' => translate('Provider_cancellation_reasons'),
                                                            'selectedReasonId' => $providerEditData['provider_cancellation_reason_id'] ?? '',
                                                            'selectedOptionId' => $providerEditData['provider_cancellation_reason_option_id'] ?? '',
                                                        ])
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">{{ translate('Remarks') }} ({{ translate('Optional') }})</label>
                                                        <textarea name="provider_cancellation_remarks" class="form-control" rows="2" placeholder="{{ translate('Enter_cancellation_remarks') }}" disabled>{{ $providerEditData['provider_cancellation_remarks'] ?? '' }}</textarea>
                                                    </div>
                                                </div>
                                            </div>
                                            @endif
                                            <div class="col-12">
                                                <label class="form-label">{{ translate('Full_Address') }}</label>
                                                <textarea name="full_address" class="form-control" rows="2" placeholder="{{ translate('Full_Address') }}">{{ $providerEditData['full_address'] ?? '' }}</textarea>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">{{ translate('Service_Areas') }}</label>
                                                <textarea name="service_areas" class="form-control" rows="2" placeholder="{{ translate('Service_Areas') }}">{{ $providerEditData['service_areas'] ?? '' }}</textarea>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Zone') }}</label>
                                                <select name="zone_ids[]" id="provider-zone-select" class="form-select zone-tree-select" multiple>
                                                    @foreach($zoneTreeOptions as $zOpt)
                                                        <option value="{{ $zOpt['id'] }}"
                                                                data-zone-prefix="{{ $zOpt['prefix'] ?? '' }}"
                                                                data-zone-name="{{ $zOpt['name'] ?? '' }}"
                                                                data-zone-description="{{ $zOpt['description'] ?? '' }}"
                                                                {{ in_array((string) $zOpt['id'], $providerZoneIdsForEdit, true) ? 'selected' : '' }}>{{ $zOpt['label'] }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                @include('leadmanagement::admin.leads.partials._area-select', [
                                                    'areaSelectId' => 'provider-area-select',
                                                    'areaSelected' => $providerEditData['area_id'] ?? '',
                                                    'areaZoneIds' => $providerZoneIdsForEdit,
                                                    'areaZoneScoped' => true,
                                                ])
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Service_Category') }}</label>
                                                <select name="provider_service_category" id="provider-category-select" class="form-select js-select" disabled>
                                                    <option value="">{{ translate('Select_Category') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ translate('Sub_Category') }}</label>
                                                <select name="provider_service_subcategory" id="provider-subcategory-select" class="form-select js-select" disabled>
                                                    <option value="">{{ translate('Select_Sub_Category') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">{{ translate('Service_Details') }}</label>
                                                <textarea name="provider_service_details" class="form-control" rows="3" placeholder="{{ translate('Service_Details') }}">{{ $providerEditData['provider_service_details'] ?? '' }}</textarea>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                        <button type="button"
                                                class="btn btn--secondary"
                                                data-bs-dismiss="modal">
                                            {{ translate('Cancel') }}
                                        </button>
                                        <button type="submit" class="btn btn-primary">
                                            {{ $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER ? translate('Update') : translate('Mark_as_Provider_Lead') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    @php
                        $leadCallLogOpen = app(\Modules\LeadManagement\Services\LeadOpenStatusService::class)->isLeadOpen($lead);
                        $leadCallLogExistingFollowup = ($lead->next_followup_at && $lead->next_followup_at->isFuture())
                            ? $lead->next_followup_at->format('d M, h:i A')
                            : null;
                        $leadCallLogWaContext = app(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::class)
                            ->contextForLead($lead);
                    @endphp
                    @include('leadmanagement::admin.calls._manual_call_log_modal', [
                        'entityType' => 'lead',
                        'storeUrl' => route('admin.lead.call-logs.store', $lead->id),
                        'updateUrlTemplate' => route('admin.lead.call-logs.update', [$lead->id, '__FOLLOWUP__']),
                        'providerSearchUrl' => route('admin.lead.search-providers'),
                        'whatsappTemplatesUrl' => route('admin.lead.call-logs.whatsapp-templates'),
                        'whatsappDraftUrl' => route('admin.lead.call-logs.whatsapp-draft', $lead->id),
                        'customerName' => $lead->name ?: '',
                        'customerPhone' => $lead->phone_number ?: '',
                        'customerLabel' => translate('Customer'),
                        'canScheduleFollowup' => $leadCallLogOpen,
                        'followupRequiredByDefault' => $leadCallLogOpen && $leadCallLogExistingFollowup === null,
                        'existingFutureFollowup' => $leadCallLogExistingFollowup,
                        'whatsappContext' => $leadCallLogWaContext,
                        'inModal' => !empty($inModal),
                    ])

                    <div class="modal fade" id="addFollowupModal" tabindex="-1" aria-labelledby="addFollowupModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title" id="addFollowupModalLabel">{{ translate('Add_Follow_up') }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST"
                                      action="{{ route('admin.lead.followups.store', $lead->id) }}"
                                      enctype="multipart/form-data"
                                      id="add-followup-form">
                                    @csrf
                                    <input type="hidden" name="followup_mode" id="followup-mode-input" value="{{ old('followup_mode', 'add') }}">
                                    @if(!empty($inModal))
                                        <input type="hidden" name="in_modal" value="1">
                                    @endif
                                    <div class="modal-body pt-0">
                                        <div class="mb-3 d-none" id="followup-status-group">
                                            <label class="form-label">{{ translate('Status') }}</label>
                                            <div class="d-flex flex-wrap gap-3">
                                                <div class="form-check">
                                                    <input class="form-check-input"
                                                           type="radio"
                                                           name="followup_action"
                                                           id="followup-action-taken"
                                                           value="{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_TAKEN }}"
                                                           {{ old('followup_action', \Modules\LeadManagement\Entities\LeadFollowup::STATUS_TAKEN) === \Modules\LeadManagement\Entities\LeadFollowup::STATUS_TAKEN ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="followup-action-taken">{{ translate('Taken') }}</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input"
                                                           type="radio"
                                                           name="followup_action"
                                                           id="followup-action-reschedule"
                                                           value="{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE }}"
                                                           {{ old('followup_action') === \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="followup-action-reschedule">{{ translate('Cannot_take_now') }}</label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="followup-modal-section mb-3" id="followup-current-section">
                                            <h6 class="followup-modal-section-title" id="followup-current-section-title">{{ translate('This_Follow_up') }}</h6>
                                            <div class="row g-3 mb-3">
                                                <div class="col-sm-6" id="followup-datetime-group">
                                                    <label class="form-label">{{ translate('Date_Time') }}</label>
                                                    <input type="datetime-local"
                                                           name="followup_at"
                                                           id="followup-at-input"
                                                           class="form-control"
                                                           value="{{ now()->format('Y-m-d\TH:i') }}"
                                                           readonly>
                                                    <div class="form-text">{{ translate('Follow_up_taken_at_recorded_now') }}</div>
                                                </div>
                                                <div class="col-sm-6" id="followup-channel-group">
                                                    <label class="form-label">{{ translate('Follow_up_Taken_on') }}</label>
                                                    <select name="contact_channel"
                                                            id="followup-contact-channel"
                                                            class="form-control js-select">
                                                        <option value="{{ \Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_CALL }}" {{ old('contact_channel', \Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_CALL) === \Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_CALL ? 'selected' : '' }}>
                                                            {{ translate('Call') }}
                                                        </option>
                                                        <option value="{{ \Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_WHATSAPP }}" {{ old('contact_channel') === \Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_WHATSAPP ? 'selected' : '' }}>
                                                            {{ translate('WhatsApp') }}
                                                        </option>
                                                    </select>
                                                    @error('contact_channel')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                    @enderror
                                                </div>
                                            </div>
                                            <div class="mb-3 d-none" id="followup-recording-group">
                                                <label class="form-label">{{ translate('Voice_Recording') }}</label>
                                                <input type="file"
                                                       name="recording"
                                                       id="followup-recording-input"
                                                       class="form-control"
                                                       accept="audio/*,video/mp4,.mp3,.wav,.webm,.ogg,.m4a,.aac,.mp4">
                                                <div class="form-text">{{ translate('Upload_call_recording_optional_max_10MB') }}</div>
                                                @error('recording')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div class="mb-3 d-none" id="followup-proof-group">
                                                <label class="form-label">{{ translate('WhatsApp_proof') }} <span class="text-danger">*</span></label>
                                                <input type="file"
                                                       name="proof"
                                                       id="followup-proof-input"
                                                       class="form-control"
                                                       accept="image/*,.pdf">
                                                <div class="form-text">{{ translate('Upload_whatsapp_screenshot_proof') }}</div>
                                                @error('proof')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div class="mb-3" id="followup-remarks-group">
                                                <label class="form-label" id="followup-remarks-label">{{ translate('Remarks') }}</label>
                                                @include('adminmodule::admin.followup._cannot-take-now-reasons', ['target' => 'followup-remarks-input', 'dropdownParent' => '#addFollowupModal'])
                                                <textarea name="remarks"
                                                          id="followup-remarks-input"
                                                          class="form-control"
                                                          rows="3"
                                                          placeholder="{{ translate('Add_remarks_from_follow_up') }}">{{ old('remarks') }}</textarea>
                                                @error('remarks')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        @if(!empty($leadAllowsPendingFollowup))
                                        <div class="followup-modal-section mb-0" id="followup-next-section">
                                            <h6 class="followup-modal-section-title">{{ translate('Next_Follow_up') }}</h6>
                                            <p class="followup-modal-section-help">{{ translate('Schedule_and_priority_for_the_upcoming_follow_up') }}</p>
                                            <div class="mb-3">
                                                <label class="form-label">{{ translate('Urgency') }}</label>
                                                <select name="urgency" class="form-control js-select">
                                                    <option value="high" {{ old('urgency') === 'high' ? 'selected' : '' }}>{{ translate('High') }}</option>
                                                    <option value="medium" {{ old('urgency', 'medium') === 'medium' ? 'selected' : '' }}>{{ translate('Medium') }}</option>
                                                    <option value="low" {{ old('urgency') === 'low' ? 'selected' : '' }}>{{ translate('Low') }}</option>
                                                </select>
                                            </div>
                                            <div class="mb-3" id="next-followup-group">
                                                <label class="form-label" id="next-followup-label">
                                                    {{ translate('Next_Follow_up_Date') }} <span class="text-danger">*</span>
                                                </label>
                                                <input type="datetime-local"
                                                       name="next_followup_at"
                                                       id="next-followup-input"
                                                       class="form-control js-followup-future-only"
                                                       required
                                                       min="{{ $followupScheduleMinAt }}"
                                                       data-default="{{ $lead->next_followup_at?->format('Y-m-d\TH:i') ?? \Carbon\Carbon::tomorrow()->setTime(10, 0)->format('Y-m-d\TH:i') }}"
                                                       value="{{ old('next_followup_at', $lead->next_followup_at?->format('Y-m-d\TH:i') ?? \Carbon\Carbon::tomorrow()->setTime(10, 0)->format('Y-m-d\TH:i')) }}">
                                            </div>
                                            <div class="mb-0" id="next-followup-reason-group">
                                                <label class="form-label" id="next-followup-reason-label">
                                                    {{ translate('What_needs_to_be_done') }} <span class="text-danger">*</span>
                                                </label>
                                                @if(!empty($leadProgress))
                                                    @include('leadmanagement::admin.leads.progress._action-picker', ['target' => 'next-followup-reason-input'])
                                                @endif
                                                <textarea name="next_followup_reason"
                                                          id="next-followup-reason-input"
                                                          class="form-control"
                                                          rows="2"
                                                          required
                                                          placeholder="{{ translate('What_to_do_on_next_follow_up_placeholder') }}">{{ old('next_followup_reason', $lead->next_followup_reason) }}</textarea>
                                                @error('next_followup_reason')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                        @endif
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                        <button type="button"
                                                class="btn btn--secondary"
                                                data-bs-dismiss="modal">
                                            {{ translate('Cancel') }}
                                        </button>
                                        <button type="submit" class="btn btn--primary" id="followup-submit-btn">
                                            {{ translate('Save_changes') }}
                                        </button>
                                    </div>
                                </form>

                            </div>
                        </div>
                    </div>

                    @include('leadmanagement::admin.leads.partials._lead-edit-followup-modal')
                    @include('leadmanagement::admin.leads.partials._lead-followup-delete-modal')
                    @include('leadmanagement::admin.leads.partials._lead-comment-delete-modal')
                    @include('leadmanagement::admin.leads.partials._other-phone-link-modal')

                    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER)
                        @can('lead_outbound_enquiry_add')
                            <div class="modal fade" id="addOutboundEnquiryModal" tabindex="-1" aria-labelledby="addOutboundEnquiryModalLabel" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered modal-lg">
                                    <div class="modal-content">
                                        <div class="modal-header border-0">
                                            <h5 class="modal-title" id="addOutboundEnquiryModalLabel">{{ translate('Add_Outbound_Enquiry') }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                        </div>
                                        <form method="POST" action="{{ route('admin.lead.outbound-enquiry.store-from-lead', $lead->id) }}" enctype="multipart/form-data">
                                            @csrf
                                            @if(!empty($inModal))
                                                <input type="hidden" name="in_modal" value="1">
                                            @endif
                                            <div class="modal-body pt-0">
                                                @include('leadmanagement::admin.outbound-enquiries.partials._form_fields', [
                                                    'formPrefix' => 'outbound-lead-modal',
                                                    'defaultCustomerName' => old('customer_name', $lead->name),
                                                    'defaultPhoneNumber' => old('phone_number', $lead->phone_number),
                                                    'employees' => $employees,
                                                    'statuses' => $outboundEnquiryStatuses ?? [],
                                                    'currentEmployeeId' => auth()->id(),
                                                ])
                                            </div>
                                            <div class="modal-footer border-0 d-flex justify-content-end gap-2 pb-4">
                                                <button type="button"
                                                        class="btn btn--secondary"
                                                        data-bs-dismiss="modal">
                                                    {{ translate('Cancel') }}
                                                </button>
                                                <button type="submit" class="btn btn--primary">
                                                    {{ translate('Submit') }}
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @endcan
                    @endif

                    <div class="modal fade" id="deleteLeadModal" tabindex="-1" aria-labelledby="deleteLeadModalLabel" aria-hidden="true"
                         data-provider-search-url="{{ route('admin.lead.search-providers') }}"
                         data-lead-search-url="{{ route('admin.lead.search-leads-for-link') }}"
                         data-booking-search-url="{{ route('admin.lead.search-bookings-for-link') }}"
                         data-exclude-lead-id="{{ $lead->id }}">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title text-danger" id="deleteLeadModalLabel">{{ translate('Are_you_sure?') }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                </div>
                                <form method="POST" action="{{ route('admin.lead.destroy', $lead->id) }}" id="deleteLeadForm">
                                    @csrf
                                    @method('DELETE')
                                    @if(!empty($inModal))
                                        <input type="hidden" name="in_modal" value="1">
                                    @endif
                                    <div class="modal-body pt-0">
                                        <p class="mb-3 text-muted">
                                            {{ translate('Deleted_leads_help') }}
                                        </p>

                                        <div class="mb-3">
                                            <label class="form-label" for="deletion_reason_type">{{ translate('Deletion_reason_type') }}</label>
                                            <select name="deletion_reason_type"
                                                    id="deletion_reason_type"
                                                    class="form-control @error('deletion_reason_type') is-invalid @enderror js-select"
                                                    required>
                                                <option value="">{{ translate('Select') }}</option>
                                                @foreach(\Modules\LeadManagement\Entities\Lead::deletionReasonTypes() as $typeKey => $typeLabel)
                                                    <option value="{{ $typeKey }}" @selected(old('deletion_reason_type') === $typeKey)>
                                                        {{ translate($typeLabel) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('deletion_reason_type')
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-3 d-none" id="delete-proof-provider-wrap">
                                            <label class="form-label" for="deletion_linked_provider_id">{{ translate('Provider') }}</label>
                                            <select name="deletion_linked_provider_id"
                                                    id="deletion_linked_provider_id"
                                                    class="form-control @error('deletion_linked_provider_id') is-invalid @enderror js-select"
                                                    data-placeholder="{{ translate('Search_and_select_provider') }}">
                                                @if(old('deletion_linked_provider_id'))
                                                    <option value="{{ old('deletion_linked_provider_id') }}" selected></option>
                                                @endif
                                            </select>
                                            @error('deletion_linked_provider_id')
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-3 d-none" id="delete-proof-lead-wrap">
                                            <label class="form-label" for="deletion_linked_lead_id">{{ translate('Lead') }}</label>
                                            <select name="deletion_linked_lead_id"
                                                    id="deletion_linked_lead_id"
                                                    class="form-control @error('deletion_linked_lead_id') is-invalid @enderror js-select"
                                                    data-placeholder="{{ translate('Search_and_select_lead') }}">
                                                @if(old('deletion_linked_lead_id'))
                                                    <option value="{{ old('deletion_linked_lead_id') }}" selected></option>
                                                @endif
                                            </select>
                                            @error('deletion_linked_lead_id')
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-3 d-none" id="delete-proof-booking-wrap">
                                            <label class="form-label" for="deletion_linked_booking_id">{{ translate('Booking') }}</label>
                                            <select name="deletion_linked_booking_id"
                                                    id="deletion_linked_booking_id"
                                                    class="form-control @error('deletion_linked_booking_id') is-invalid @enderror js-select"
                                                    data-placeholder="{{ translate('Search_and_select_booking') }}">
                                                @if(old('deletion_linked_booking_id'))
                                                    <option value="{{ old('deletion_linked_booking_id') }}" selected></option>
                                                @endif
                                            </select>
                                            @error('deletion_linked_booking_id')
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-0" id="delete-proof-notes-wrap">
                                            <label class="form-label" for="deletion_reason">{{ translate('Remarks') }}</label>
                                            <textarea name="deletion_reason"
                                                      id="deletion_reason"
                                                      class="form-control @error('deletion_reason') is-invalid @enderror"
                                                      rows="3"
                                                      minlength="3"
                                                      maxlength="1000"
                                                      required
                                                      placeholder="{{ translate('Why_is_this_lead_being_deleted') }}">{{ old('deletion_reason') }}</textarea>
                                            @error('deletion_reason')
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 d-flex justify-content-center gap-3 pb-4">
                                        <button type="button"
                                                class="btn btn--secondary"
                                                data-bs-dismiss="modal">
                                            {{ translate('Cancel') }}
                                        </button>
                                        <button type="submit" class="btn btn-danger" id="deleteLeadSubmitBtn" disabled>
                                            {{ translate('Delete_Lead') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    @if($errors->has('deletion_reason') || $errors->has('deletion_reason_type') || $errors->has('deletion_linked_provider_id') || $errors->has('deletion_linked_lead_id') || $errors->has('deletion_linked_booking_id'))
                        <script>
                            document.addEventListener('DOMContentLoaded', function () {
                                var modal = document.getElementById('deleteLeadModal');
                                if (modal && window.bootstrap) {
                                    window.bootstrap.Modal.getOrCreateInstance(modal).show();
                                }
                            });
                        </script>
                    @endif

        </div>
    </div>

    @include('leadmanagement::admin.leads.partials._lead-status-modals')

    @if(empty($leadProgress))
    @include('adminmodule::admin.workflow.partials._next-step-fab', ['workflowContext' => $workflowContext ?? [], 'wfCanEdit' => auth()->user()?->can('lead_update')])
    @endif
    @include('adminmodule::admin.workflow.partials._scripts', ['workflowContext' => $workflowContext ?? [], 'wfEntityType' => 'lead', 'wfEntityId' => (int) $lead->id])
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-phone-display.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-phone-display.css')) ?: 1 }}"/>
    @include('zonemanagement::admin.partials._zone-select2-assets')
    <link rel="stylesheet" href="{{ asset('assets/chatting-module/css/staff-chat-entity-badges.css') }}?v={{ @filemtime(public_path('assets/chatting-module/css/staff-chat-entity-badges.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/lead-detail-redesign.css') }}?v={{ (@filemtime(public_path('assets/admin-module/css/lead-detail-redesign.css')) ?: time()) }}-h9">
    @include('leadmanagement::admin.leads.partials._comment-attachments-styles')
    <style>
        .lead-detail-v2 .lead-name {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: .25rem;
            max-width: 100%;
            min-width: 0;
        }
        .lead-detail-v2 .lead-name__text {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .lead-detail-v2 .lead-name .lead-status-edit-btn {
            flex: 0 0 auto;
        }

        .btn-lead-type-invalid:hover:not(:disabled) {
            background-color: #dc3545 !important; /* Bootstrap danger */
            border-color: #dc3545 !important;
            color: #fff !important;
        }

        .btn-lead-type-customer:hover:not(:disabled) {
            background-color: #198754 !important; /* Bootstrap success */
            border-color: #198754 !important;
            color: #fff !important;
        }

        .btn-lead-type-provider:hover:not(:disabled) {
            background-color: #0d6efd !important; /* Bootstrap primary */
            border-color: #0d6efd !important;
            color: #fff !important;
        }

        .btn-lead-type-future:hover:not(:disabled) {
            background-color: #0dcaf0 !important; /* Bootstrap info (light blue) */
            border-color: #0dcaf0 !important;
            color: #fff !important;
        }

        .btn-lead-type-non-responsive:hover:not(:disabled) {
            background-color: #6c757d !important;
            border-color: #6c757d !important;
            color: #fff !important;
        }

        .lead-detail-history-card .card-body {
            overflow: visible;
        }
        .lead-followup-history-table th {
            font-size: 0.8125rem;
            white-space: nowrap;
        }
        .lead-followup-history-table td {
            font-size: 0.875rem;
            vertical-align: middle;
        }
        .followup-modal-section {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1rem 1rem 0.25rem;
            background: #f8fafc;
        }
        .followup-modal-section + .followup-modal-section {
            margin-top: 1rem;
        }
        .followup-modal-section-title {
            font-size: 0.875rem;
            font-weight: 600;
            color: #334155;
            margin-bottom: 0.875rem;
        }
        .followup-modal-section-help {
            font-size: 0.8125rem;
            color: #64748b;
            margin-top: -0.5rem;
            margin-bottom: 0.875rem;
        }
        .voice-call-details-panel {
            background: #f8f9fb;
            border-top: 1px solid #e9ecef;
        }
        .voice-call-detail-box {
            border: 1px solid #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            background: #fff;
        }
        .voice-call-detail-box__header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            background: #fff;
            border-bottom: 1px solid #e9ecef;
            font-weight: 600;
            font-size: 13px;
            padding: 8px 12px;
        }
        .voice-call-detail-box__header-title {
            display: flex;
            align-items: center;
            gap: 6px;
            min-width: 0;
        }
        .voice-call-detail-box__header .material-icons {
            font-size: 18px;
            color: #6c757d;
        }
        .voice-call-detail-box .card-body {
            padding: 12px;
        }
        .voice-call-copy-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border: none;
            background: transparent;
            color: #6c757d;
            border-radius: 6px;
            flex-shrink: 0;
        }
        .voice-call-copy-btn:hover {
            background: #f1f3f5;
            color: #495057;
        }
        .voice-call-transcript {
            max-height: 320px;
            overflow: auto;
            padding: 16px;
            font-size: 13px;
            line-height: 1.55;
            text-align: left;
            background: #fff;
            color: #212529;
        }
        .voice-call-transcript-line {
            margin-bottom: 6px;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .voice-call-transcript-line--user {
            color: #0d6efd;
        }
        .voice-call-transcript-line--llm {
            color: #495057;
        }
        .voice-call-details-top-row {
            align-items: stretch;
        }
        .voice-call-left-stack {
            min-height: 100%;
        }
        .voice-call-recording-card {
            flex: 0 0 auto;
        }
        .voice-call-summary-card {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-height: 180px;
        }
        .voice-call-summary-body {
            flex: 1 1 auto;
            min-height: 140px;
            overflow: auto;
        }
        .voice-call-extracted-card {
            display: flex;
            flex-direction: column;
        }
        .voice-call-extracted-body {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-height: 0;
            overflow: hidden;
        }
        .voice-call-extracted-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            flex: 1 1 auto;
            height: 100%;
            overflow: auto;
            align-content: start;
        }
        @media (max-width: 1200px) {
            .voice-call-extracted-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }
        @media (max-width: 768px) {
            .voice-call-extracted-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        .voice-call-extracted-item {
            background: #f8f9fb;
            border: 1px solid #eef1f4;
            border-radius: 8px;
            padding: 10px 12px;
            min-width: 0;
        }
        .voice-call-extracted-item__label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6c757d;
            margin-bottom: 4px;
        }
        .voice-call-extracted-item__value {
            font-size: 14px;
            font-weight: 500;
            word-break: break-word;
        }
        .voice-call-recording-box .voice-call-audio-player {
            display: block;
            width: 100%;
            height: 54px;
        }
        .lead-followup-history-table tbody tr.voice-call-details-row > td {
            box-shadow: inset 0 3px 6px rgba(0, 0, 0, 0.04);
            background: #f8f9fb !important;
        }
        .lead-change-history-table th {
            font-size: 0.8125rem;
            white-space: nowrap;
        }
        .lead-change-history-table td {
            font-size: 0.875rem;
            vertical-align: middle;
        }
        .lead-comments-panel {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .lead-comments-list-wrap {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1rem;
            max-height: 420px;
            overflow: auto;
        }
        .lead-comments-list {
            display: flex;
            flex-direction: column;
            gap: .85rem;
        }
        .lead-comments-empty {
            color: #94a3b8;
            font-size: .875rem;
            text-align: center;
            padding: 2rem 1rem;
        }
        .lead-comment-item {
            display: grid;
            grid-template-columns: 36px 1fr;
            gap: .75rem;
            align-items: start;
        }
        .lead-comment-item.is-pinned .lead-comment-card {
            border-color: #fcd34d;
            background: #fffbeb;
        }
        .lead-comment-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #dbeafe;
            color: #1d4ed8;
            font-size: .72rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .lead-comment-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: .75rem .9rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .lead-comment-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: .5rem;
            margin-bottom: .4rem;
        }
        .lead-comment-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem .5rem;
            font-size: .78rem;
            color: #64748b;
        }
        .lead-comment-meta strong {
            color: #0f172a;
            font-size: .84rem;
            font-weight: 650;
        }
        .lead-comment-time {
            color: #94a3b8;
        }
        .lead-comment-pin-badge {
            display: inline-flex;
            align-items: center;
            gap: .15rem;
            color: #b45309;
            font-weight: 600;
        }
        .lead-comment-pin-badge .material-icons {
            font-size: 14px;
        }
        .lead-comment-actions {
            display: inline-flex;
            align-items: center;
            gap: .15rem;
            flex-shrink: 0;
        }
        .lead-comment-actions .material-icons {
            font-size: 18px;
        }
        .lead-comment-actions .btn-link {
            color: #64748b;
            line-height: 1;
            min-width: 28px;
            min-height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .lead-comment-actions .btn-link:hover {
            color: #0f172a;
        }
        .lead-comment-body {
            font-size: .9rem;
            color: #1e293b;
            line-height: 1.5;
            word-break: break-word;
        }
        .lead-comment-body .staff-chat-entity-link {
            margin-right: 0.25rem;
        }
        .lead-comment-compose {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: .625rem .75rem;
            background: #fafbfc;
        }
        .lead-comment-compose__input {
            width: 100%;
            min-height: 56px;
            resize: vertical;
            background: #fff;
        }
        .lead-comment-compose__input:focus {
            box-shadow: 0 0 0 2px rgba(37, 39, 77, .1);
        }
        .lead-comment-compose__footer {
            border-top: 1px solid #e2e8f0;
        }
        .lead-comment-compose .staff-chat-compose-tools {
            margin-bottom: 0;
        }
        .lead-comment-compose .staff-chat-compose-editor > textarea.staff-chat-compose-backing,
        .lead-comment-compose .staff-chat-compose-editor > textarea.staff-chat-message-input {
            position: absolute !important;
            width: 1px !important;
            height: 1px !important;
            min-height: 0 !important;
            padding: 0 !important;
            margin: 0 !important;
            border: 0 !important;
            opacity: 0 !important;
            pointer-events: none !important;
            overflow: hidden !important;
            resize: none !important;
            clip: rect(0, 0, 0, 0) !important;
            left: 0 !important;
            top: 0 !important;
            z-index: -1 !important;
        }
    </style>
@endpush

@push('script')
    <script>
        window.addEventListener('call-wrapup:updated', function () {
            window.location.reload();
        });

        window.leadShowModal = function ($modal) {
            if (!$modal || !$modal.length || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
                return;
            }
            bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        };

        window.leadHideModal = function ($modal) {
            if (!$modal || !$modal.length || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
                return;
            }
            var instance = bootstrap.Modal.getInstance($modal[0]);
            if (instance) {
                instance.hide();
            }
        };

        (function ($) {
            "use strict";

            (function restoreLeadIndexBackLinks() {
                try {
                    var stored = sessionStorage.getItem('admin_lead_index_return_url');
                    if (!stored || stored.indexOf('/admin/lead') === -1 || /\/admin\/lead\/\d+/.test(stored.split('?')[0])) {
                        return;
                    }
                    document.querySelectorAll('.lead-detail-topbar a[href]').forEach(function (link) {
                        link.setAttribute('href', stored);
                    });
                } catch (e) {}
            })();

            $(function () {
                window.loadZoneAreasForSelect = function ($select, zoneIds) {
                    if (!$select || !$select.length) {
                        return;
                    }
                    var current = $select.val();
                    var placeholder = $select.data('placeholder') || '';
                    var ids = (zoneIds || []).filter(Boolean);
                    $.get(@json(route('admin.zone.areas')), {zone_ids: ids}, function (res) {
                        var areas = (res && res.areas) || [];
                        if ($select.data('select2')) {
                            $select.select2('destroy');
                        }
                        var selectedValues = Array.isArray(current) ? current.map(String) : (current ? [String(current)] : []);
                        $select.find('option').not('[value=""]').remove();
                        if (!$select.find('option[value=""]').length && !$select.prop('multiple')) {
                            $select.append(new Option(placeholder, '', false, false));
                        }
                        var found = {};
                        areas.forEach(function (area) {
                            var selected = selectedValues.indexOf(String(area.id)) !== -1;
                            if (selected) {
                                found[String(area.id)] = true;
                            }
                            $select.append(new Option(area.name, area.id, selected, selected));
                        });
                        selectedValues.forEach(function (value) {
                            if (value && !found[value]) {
                                $select.append(new Option(value, value, true, true));
                            }
                        });
                        var opts = {
                            width: '100%',
                            tags: true,
                            placeholder: placeholder,
                            allowClear: true,
                            minimumResultsForSearch: 0
                        };
                        var $modal = $select.closest('.modal');
                        if ($modal.length) {
                            opts.dropdownParent = $modal;
                        }
                        $select.select2(opts);
                    });
                };
                $('.lead-area-select').each(function () {
                    var $el = $(this);
                    var opts = {
                        width: '100%',
                        tags: true,
                        placeholder: $el.data('placeholder') || '',
                        allowClear: true,
                        minimumResultsForSearch: 0
                    };
                    var $modal = $el.closest('.modal');
                    if ($modal.length) {
                        opts.dropdownParent = $modal;
                    }
                    $el.select2(opts);
                });
            });
        })(jQuery);
    </script>
    <script>
        (function ($) {
            "use strict";
            $(document).on('click', '.lead-card-edit-btn', function () {
                var $card = $(this).closest('.panel, .card, .action-card');
                $card.find('.lead-card-view').addClass('d-none');
                $card.find('.lead-card-edit').removeClass('d-none');
                if (typeof window.applyFollowupFutureMin === 'function') {
                    window.applyFollowupFutureMin($card);
                }
                $card.find('.lead-card-edit .js-select').each(function () {
                    if ($(this).data('select2')) $(this).select2('destroy');
                    $(this).select2({ width: '100%' });
                });
                evaluateLateFollowupCard($card.find('.lead-card-form'));
            });

            function evaluateLateFollowupCard($form) {
                if (!$form || !$form.length) {
                    return true;
                }
                var $reason = $form.find('[name="late_followup_reason"]');
                var $btn = $form.find('button[type="submit"]');
                if (!$reason.length || !$btn.length) {
                    $btn.prop('disabled', false);
                    return true;
                }
                var $at = $form.find('[name="next_followup_at"]');
                var min = $at.attr('min') || '';
                var nextVal = ($at.val() || '').trim();
                var reasonReady = window.CannotTakeNowReasons
                    ? window.CannotTakeNowReasons.isReady('late-followup-reason')
                    : (($reason.val() || '').trim().length >= 12);
                var ready = reasonReady
                    && (!$at.length || !$at.prop('required') || (nextVal !== '' && (!min || nextVal >= min)));
                $btn.prop('disabled', !ready);
                return ready;
            }

            $(document).on('input change', '.lead-card-form [name="late_followup_reason"], .lead-card-form [name="next_followup_at"], .lead-card-form [data-cannot-take-select]', function () {
                evaluateLateFollowupCard($(this).closest('.lead-card-form'));
            });
            $(document).on('submit', '.lead-card-form', function (event) {
                if (window.CannotTakeNowReasons && $(this).find('#late-followup-reason').length) {
                    window.CannotTakeNowReasons.applyToField('late-followup-reason');
                }
                if (!evaluateLateFollowupCard($(this))) {
                    event.preventDefault();
                    return false;
                }
            });
            $(document).on('click', '.lead-card-cancel', function () {
                var $card = $(this).closest('.panel, .card, .action-card');
                $card.find('.lead-card-edit').addClass('d-none');
                $card.find('.lead-card-view').removeClass('d-none');
                $card.find('.lead-card-edit .js-select').each(function () {
                    if ($(this).data('select2')) $(this).select2('destroy');
                });
            });

            var $nameView = $('#lead-name-view');
            var $nameEdit = $('#lead-name-edit');
            var $nameEditBtn = $('#lead-name-edit-btn');
            var $nameCancelBtn = $('#lead-name-cancel-btn');
            var $nameInput = $('#lead-name-input');

            if ($nameView.length && $nameEdit.length) {
                $nameEditBtn.on('click', function () {
                    $nameView.addClass('d-none');
                    $nameEdit.removeClass('d-none');
                    $nameInput.trigger('focus').trigger('select');
                });
                $nameCancelBtn.on('click', function () {
                    $nameEdit.addClass('d-none');
                    $nameView.removeClass('d-none');
                });
            }

            var $assigneeView = $('#lead-assignee-view');
            var $assigneeEdit = $('#lead-assignee-edit');
            var $assigneeEditBtn = $('#lead-assignee-edit-btn');
            var $assigneeCancelBtn = $('#lead-assignee-cancel-btn');
            var $assigneeSelect = $('#lead-assignee-select');

            if ($assigneeView.length && $assigneeEdit.length) {
                function openAssigneeEdit() {
                    $assigneeView.addClass('d-none');
                    $assigneeEdit.removeClass('d-none');
                    $assigneeEditBtn.addClass('d-none');
                    $assigneeCancelBtn.removeClass('d-none');
                    if ($assigneeSelect.length && !$assigneeSelect.data('select2')) {
                        $assigneeSelect.select2({ width: '100%' });
                    }
                }

                function closeAssigneeEdit() {
                    $assigneeEdit.addClass('d-none');
                    $assigneeView.removeClass('d-none');
                    $assigneeCancelBtn.addClass('d-none');
                    $assigneeEditBtn.removeClass('d-none');
                    if ($assigneeSelect.length && $assigneeSelect.data('select2')) {
                        $assigneeSelect.select2('destroy');
                    }
                }

                $assigneeEditBtn.on('click', openAssigneeEdit);
                $assigneeCancelBtn.on('click', closeAssigneeEdit);
            }

            var providerSearchUrl = @json(route('admin.lead.search-providers'));
            var $tempProviderView = $('#lead-temporary-provider-view');
            var $tempProviderEdit = $('#lead-temporary-provider-edit');
            var $tempProviderEditBtn = $('#lead-temporary-provider-edit-btn');
            var $tempProviderCancelBtn = $('#lead-temporary-provider-cancel-btn');
            var $tempProviderSelect = $('#lead-temporary-provider-select');
            var $tempProviderClearBtn = $('#lead-temporary-provider-clear-btn');

            function destroyTempProviderSelect2() {
                if ($tempProviderSelect.length && $tempProviderSelect.data('select2')) {
                    $tempProviderSelect.select2('destroy');
                }
            }

            function initTempProviderSelect2() {
                if (!$tempProviderSelect.length) {
                    return;
                }
                destroyTempProviderSelect2();
                var selected = $tempProviderSelect.data('selected') || '';
                var tempProviderSelectOpts = {
                    width: '100%',
                    allowClear: true,
                    placeholder: $tempProviderSelect.data('placeholder') || '',
                    ajax: {
                        url: providerSearchUrl,
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return {
                                q: params.term || '',
                                selected: selected,
                            };
                        },
                        processResults: function (data) {
                            return data;
                        },
                        cache: true,
                    },
                    minimumInputLength: 0,
                    dropdownParent: $(document.body),
                };
                $tempProviderSelect.select2(tempProviderSelectOpts);

                if (selected) {
                    $.get(providerSearchUrl, {
                        selected: selected,
                    }, function (data) {
                        var match = (data.results || []).find(function (item) {
                            return String(item.id) === String(selected);
                        });
                        if (match) {
                            var option = new Option(match.text, match.id, true, true);
                            $tempProviderSelect.append(option).trigger('change');
                        }
                    });
                }
            }

            if ($tempProviderView.length && $tempProviderEdit.length) {
                function openTempProviderEdit() {
                    $tempProviderView.addClass('d-none');
                    $tempProviderEdit.removeClass('d-none');
                    $tempProviderEditBtn.addClass('d-none');
                    $tempProviderCancelBtn.removeClass('d-none');
                    initTempProviderSelect2();
                }

                function closeTempProviderEdit() {
                    destroyTempProviderSelect2();
                    $tempProviderEdit.addClass('d-none');
                    $tempProviderView.removeClass('d-none');
                    $tempProviderCancelBtn.addClass('d-none');
                    $tempProviderEditBtn.removeClass('d-none');
                }

                $tempProviderEditBtn.on('click', openTempProviderEdit);
                $tempProviderCancelBtn.on('click', closeTempProviderEdit);
                $tempProviderClearBtn.on('click', function () {
                    $tempProviderSelect.val(null).trigger('change');
                    $(this).closest('form').trigger('submit');
                });
            }
        })(jQuery);
    </script>
    <script>
        (function ($) {
            "use strict";

            var providerSearchUrl = @json(route('admin.lead.search-providers'));

            var followupModalLabels = {
                take: @json(translate('Take_Follow_up')),
                add: @json(translate('Add_Follow_up')),
                nextFollowup: @json(translate('Next_Follow_up_Date')),
                rescheduleTo: @json(translate('New_follow_up_time')),
                saveChanges: @json(translate('Save_changes')),
                reschedule: @json(translate('Cannot_take_now')),
                callChannel: @json(\Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_CALL),
                whatsappChannel: @json(\Modules\LeadManagement\Entities\LeadFollowup::CHANNEL_WHATSAPP),
                thisFollowup: @json(translate('This_Follow_up')),
                rescheduleDetails: @json(translate('Cannot_take_now_details')),
                remarks: @json(translate('Remarks')),
                reasonForReschedule: @json(translate('Why_I_cannot_take_this_now')),
                remarksPlaceholder: @json(translate('Add_remarks_from_follow_up')),
                reschedulePlaceholder: @json(translate('Add_a_note_about_why_you_cannot_take_this_follow_up_now')),
                whatNeedsToBeDone: @json(translate('What_needs_to_be_done'))
            };

            function toggleFollowupRecordingField() {
                var channel = $('#followup-contact-channel').val();
                var $group = $('#followup-recording-group');
                var $input = $('#followup-recording-input');
                var showRecording = channel === followupModalLabels.callChannel
                    && !$('#followup-datetime-group').hasClass('d-none');

                if (showRecording) {
                    $group.removeClass('d-none');
                } else {
                    $group.addClass('d-none');
                    $input.val('');
                }

                var $proofGroup = $('#followup-proof-group');
                var $proofInput = $('#followup-proof-input');
                var showProof = channel === followupModalLabels.whatsappChannel
                    && !$('#followup-datetime-group').hasClass('d-none');
                if (showProof) {
                    $proofGroup.removeClass('d-none');
                    $proofInput.prop('required', true);
                } else {
                    $proofGroup.addClass('d-none');
                    $proofInput.val('').prop('required', false);
                }
            }

            function defaultNextFollowupLocal() {
                var d = new Date();
                d.setDate(d.getDate() + 1);
                d.setHours(10, 0, 0, 0);
                d.setMinutes(d.getMinutes() - d.getTimezoneOffset());

                return d.toISOString().slice(0, 16);
            }

            function configureFollowupModal(mode) {
                mode = mode || 'add';
                $('#followup-mode-input').val(mode);

                if (mode === 'take') {
                    $('#addFollowupModalLabel').text(followupModalLabels.take);
                    $('#followup-status-group').removeClass('d-none');
                    $('#next-followup-input').val(defaultNextFollowupLocal());
                } else {
                    $('#addFollowupModalLabel').text(followupModalLabels.add);
                    $('#followup-status-group').addClass('d-none');
                    $('#followup-action-taken').prop('checked', true);
                }

                toggleFollowupActionFields();
            }

            function toggleFollowupRemarksRequired() {
                var mode = $('#followup-mode-input').val() || 'add';
                var action = $('input[name="followup_action"]:checked').val() || '{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_TAKEN }}';
                var isTake = mode === 'take';
                var isReschedule = isTake && action === '{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE }}';
                var isTakeTaken = isTake && !isReschedule;
                var $label = $('#followup-remarks-label');
                var $input = $('#followup-remarks-input');
                var required = isTakeTaken;

                $input.prop('required', required);
                $label.contents().filter(function () {
                    return this.nodeType === 3;
                }).remove();
                $label.find('.text-danger').remove();
                $label.prepend(document.createTextNode((isReschedule ? followupModalLabels.reasonForReschedule : followupModalLabels.remarks) + ' '));
                if (required) {
                    $label.append('<span class="text-danger">*</span>');
                }
                $input.attr('placeholder', isReschedule ? followupModalLabels.reschedulePlaceholder : followupModalLabels.remarksPlaceholder);
            }

            function toggleFollowupActionFields() {
                var mode = $('#followup-mode-input').val() || 'add';
                var action = $('input[name="followup_action"]:checked').val() || '{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_TAKEN }}';
                var isReschedule = mode === 'take' && action === '{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE }}';

                $('#followup-datetime-group, #followup-channel-group').toggleClass('d-none', isReschedule);
                $('#followup-at-input').prop('required', !isReschedule);
                $('#next-followup-reason-group').toggleClass('d-none', isReschedule);
                $('#next-followup-reason-input').prop('required', !isReschedule);

                if (isReschedule) {
                    $('#followup-recording-input').val('');
                    $('#followup-recording-group').addClass('d-none');
                    $('#followup-proof-input').val('').prop('required', false);
                    $('#followup-proof-group').addClass('d-none');
                    $('#followup-current-section-title').text(followupModalLabels.rescheduleDetails);
                    $('#next-followup-label').html(followupModalLabels.rescheduleTo + ' <span class="text-danger">*</span>');
                    $('#followup-submit-btn').text(followupModalLabels.reschedule);
                } else {
                    $('#followup-current-section-title').text(followupModalLabels.thisFollowup);
                    $('#next-followup-label').html(followupModalLabels.nextFollowup + ' <span class="text-danger">*</span>');
                    $('#followup-submit-btn').text(followupModalLabels.saveChanges);
                    toggleFollowupRecordingField();
                }

                toggleFollowupRemarksRequired();
                if (window.CannotTakeNowReasons) {
                    if (isReschedule) {
                        window.CannotTakeNowReasons.setVisible('followup-remarks-input', true);
                    } else {
                        window.CannotTakeNowReasons.clearIfPreset('followup-remarks-input');
                    }
                }
                applyFollowupFutureMin($('#addFollowupModal'));
                evaluateLeadFollowupSubmit();
            }

            function evaluateLeadFollowupSubmit() {
                var mode = $('#followup-mode-input').val() || 'add';
                var action = $('input[name="followup_action"]:checked').val() || '';
                var $btn = $('#followup-submit-btn');
                if (!$btn.length) {
                    return true;
                }
                if (mode !== 'take' || action !== '{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE }}') {
                    $btn.prop('disabled', false);
                    return true;
                }
                var reasonReady = window.CannotTakeNowReasons
                    ? window.CannotTakeNowReasons.isReady('followup-remarks-input')
                    : (($('#followup-remarks-input').val() || '').trim().length >= 12);
                var $next = $('#next-followup-input');
                var nextVal = ($next.val() || '').trim();
                var min = $next.attr('min') || '';
                var nextReady = !$next.length || (nextVal !== '' && (!min || nextVal >= min));
                var ready = reasonReady && nextReady;
                $btn.prop('disabled', !ready);
                return ready;
            }

            function localFollowupScheduleMin() {
                var now = new Date();
                now.setSeconds(0, 0);
                now.setMilliseconds(0);
                now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
                return now.toISOString().slice(0, 16);
            }

            function applyFollowupFutureMin($root) {
                var min = localFollowupScheduleMin();
                ($root && $root.length ? $root : $(document)).find('input.js-followup-future-only').each(function () {
                    var $input = $(this);
                    $input.attr('min', min);
                    if ($input.val() && $input.val() < min) {
                        var fallback = $input.data('default');
                        $input.val(fallback && fallback >= min ? fallback : min);
                    }
                });
            }

            window.applyFollowupFutureMin = applyFollowupFutureMin;

            $(function () {
                var $modal = $('#addFollowupModal');

                $modal.on('show.bs.modal', function (event) {
                    var $trigger = $(event.relatedTarget);
                    var mode = $trigger.data('followup-mode') || 'add';
                    configureFollowupModal(mode);
                    applyFollowupFutureMin($modal);
                    evaluateLeadFollowupSubmit();
                });

                $(document).on('change', '#followup-contact-channel', toggleFollowupRecordingField);
                $(document).on('change', 'input[name="followup_action"]', toggleFollowupActionFields);
                $('#add-followup-form').on('input change', '#followup-remarks-input, #next-followup-input, [data-cannot-take-select]', evaluateLeadFollowupSubmit);
                $('#add-followup-form').on('submit', function (event) {
                    var mode = $('#followup-mode-input').val() || 'add';
                    var action = $('input[name="followup_action"]:checked').val() || '';
                    if (mode === 'take' && action === '{{ \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE }}') {
                        var $nextReason = $('#next-followup-reason-input');
                        if (!($nextReason.val() || '').trim()) {
                            $nextReason.val(@json($lead->next_followup_reason ?: 'Continue this follow-up'));
                        }
                        if (window.CannotTakeNowReasons) {
                            window.CannotTakeNowReasons.applyToField('followup-remarks-input');
                        }
                        if (!evaluateLeadFollowupSubmit()) {
                            event.preventDefault();
                            return false;
                        }
                    }
                });

                @if($errors->any() && !old('call_log_form') && (old('followup_mode') || $errors->has('contact_channel') || $errors->has('recording') || $errors->has('next_followup_at')))
                configureFollowupModal(@json(old('followup_mode', 'add')));
                leadShowModal($modal);
                @endif
            });
        })(jQuery);
    </script>
    <script src="{{ asset('assets/admin-module/js/manual-call-log-wrapup.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/manual-call-log-wrapup.js')) ?: time() }}"></script>
    <script>
        (function ($) {
            "use strict";

            function formatTranscribedAt(iso) {
                if (!iso) {
                    return '';
                }
                var date = new Date(iso);
                if (Number.isNaN(date.getTime())) {
                    return iso;
                }
                return date.toLocaleString();
            }

            function escapeHtml(text) {
                return $('<div>').text(text || '').html();
            }

            function buildTranscriptHtml(transcript) {
                if (!transcript) {
                    return '';
                }

                var lines = transcript.split(/\r\n|\r|\n|(?=Support:|Customer:|User:)/i).filter(function (part) {
                    return String(part || '').trim() !== '';
                });

                return lines.map(function (line) {
                    var trimmed = String(line || '').trim().replace(/^Customer:/i, 'User:');
                    var lineClass = '';
                    if (/^User:/i.test(trimmed)) {
                        lineClass = 'voice-call-transcript-line--user';
                    } else if (/^Support:/i.test(trimmed)) {
                        lineClass = 'voice-call-transcript-line--llm';
                    }
                    return '<div class="voice-call-transcript-line ' + lineClass + '">' + escapeHtml(trimmed) + '</div>';
                }).join('');
            }

            function copyTextFallback(text, done) {
                var $temp = $('<textarea>').val(text).appendTo('body').select();
                try {
                    document.execCommand('copy');
                    if (typeof done === 'function') {
                        done();
                    }
                } catch (e) {
                    // ignore
                }
                $temp.remove();
            }

            function bindFollowupCopyButtons($scope) {
                $scope.find('.voice-call-copy-btn[data-copy-b64]').off('click.followupCopy').on('click.followupCopy', function () {
                    var encoded = $(this).attr('data-copy-b64') || '';
                    var text = '';
                    try {
                        text = atob(encoded);
                    } catch (e) {
                        return;
                    }

                    var done = function () {
                        toastr.success(@json(translate('Copied')));
                    };

                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).then(done).catch(function () {
                            copyTextFallback(text, done);
                        });
                    } else {
                        copyTextFallback(text, done);
                    }
                });
            }

            function pauseFollowupRecordings($scope) {
                $scope.find('.voice-call-audio-player').each(function () {
                    this.pause();
                });
            }

            function bindChangeHistoryRowHighlights() {
                $(document).off('click.changeHistoryRow', '.lead-change-history-table tbody tr.lead-change-history-row')
                    .on('click.changeHistoryRow', '.lead-change-history-table tbody tr.lead-change-history-row', function () {
                        var $row = $(this);
                        var $table = $row.closest('.lead-change-history-table');
                        var wasOpen = $row.hasClass('is-open');
                        $table.find('tr.lead-change-history-row.is-open').removeClass('is-open');
                        if (!wasOpen) {
                            $row.addClass('is-open');
                        }
                    });
            }

            function bindFollowupDetailToggles() {
                $(document).off('click.followupDetails', '.lead-followup-history-table .voice-call-details-toggle, .lead-call-log-table .voice-call-details-toggle')
                    .on('click.followupDetails', '.lead-followup-history-table .voice-call-details-toggle, .lead-call-log-table .voice-call-details-toggle', function () {
                        var $btn = $(this);
                        var $row = $btn.closest('tr');
                        var $table = $btn.closest('.lead-followup-history-table, .lead-call-log-table');
                        var $detailsRow = $row.nextAll('tr.voice-call-details-row').first();
                        if (!$detailsRow.length) {
                            return;
                        }

                        var isHidden = $detailsRow.hasClass('d-none');

                        if (isHidden) {
                            $table.find('tr.lead-followup-row.is-open, tr.lead-call-log-row.is-open').removeClass('is-open');
                            $table.find('tr.voice-call-details-row').addClass('d-none');
                            $table.find('.voice-call-details-toggle[aria-expanded="true"]').each(function () {
                                $(this).attr('aria-expanded', 'false').text(@json(translate('View')));
                            });
                            pauseFollowupRecordings($table.find('tr.voice-call-details-row'));
                        }

                        $detailsRow.toggleClass('d-none', !isHidden);
                        $row.toggleClass('is-open', isHidden);
                        $btn.attr('aria-expanded', isHidden ? 'true' : 'false');
                        $btn.text(isHidden ? @json(translate('Hide')) : @json(translate('View')));

                        if (isHidden) {
                            bindFollowupCopyButtons($detailsRow);
                        } else {
                            pauseFollowupRecordings($detailsRow);
                        }
                    });

                $(document).off('click.followupTimelineDetails', '#lead-activity-timeline .voice-call-details-toggle')
                    .on('click.followupTimelineDetails', '#lead-activity-timeline .voice-call-details-toggle', function () {
                        var $btn = $(this);
                        var $inline = $btn.closest('.timeline-content').find('.voice-call-details-inline').first();
                        if (!$inline.length) {
                            return;
                        }

                        var isHidden = $inline.hasClass('d-none');
                        $inline.toggleClass('d-none', !isHidden);
                        $btn.attr('aria-expanded', isHidden ? 'true' : 'false');
                        $btn.text(isHidden ? @json(translate('Hide')) : @json(translate('View')));

                        if (isHidden) {
                            bindFollowupCopyButtons($inline);
                        } else {
                            pauseFollowupRecordings($inline);
                        }
                    });
            }

            function renderFollowupTranscriptPanel($panel, data) {
                $panel.find('.followup-recording-summary').text(data.summary || @json(translate('No_call_summary_available')));

                var transcriptHtml = buildTranscriptHtml(data.transcript || '');
                var $transcriptCard = $panel.find('.voice-call-detail-box').last();
                $transcriptCard.find('.card-body')
                    .removeClass('p-3')
                    .addClass('p-0')
                    .html('<div class="voice-call-transcript followup-recording-transcript-wrap">' + transcriptHtml + '</div>');

                var $meta = $panel.find('.followup-transcript-meta');
                $meta.removeClass('d-none').text(
                    @json(translate('Transcribed_by')) + ' ' + @json(translate('Google_Gemini_AI'))
                    + (data.transcribed_at ? ' · ' + formatTranscribedAt(data.transcribed_at) : '')
                );

                $panel.find('.js-transcribe-followup-recording[data-has-transcript="0"]').remove();

                var transcribeUrl = String($panel.data('transcribe-url') || '');
                if (!$panel.find('.js-transcribe-followup-recording[data-force="1"]').length && data.transcript && transcribeUrl !== '') {
                    var $regenerateBtn = $('<button type="button" class="btn btn-sm btn-outline-secondary js-transcribe-followup-recording"></button>')
                        .attr('data-followup-id', $panel.data('followup-id'))
                        .attr('data-url', transcribeUrl)
                        .attr('data-force', '1')
                        .attr('data-has-transcript', '1')
                        .text(@json(translate('Regenerate')));
                    $panel.find('.voice-call-extracted-card .voice-call-detail-box__header').append($regenerateBtn);
                }

                var $transcriptHeaderActions = $transcriptCard.find('.voice-call-detail-box__header .d-flex.align-items-center.gap-1');
                $transcriptHeaderActions.find('.js-transcribe-followup-recording[data-has-transcript="0"]').remove();

                if (data.summary && !$panel.find('.voice-call-summary-card .voice-call-copy-btn').length) {
                    var $copyBtn = $('<button type="button" class="voice-call-copy-btn"></button>')
                        .attr('title', @json(translate('Copy')))
                        .html('<span class="material-icons" aria-hidden="true">content_copy</span>');
                    $copyBtn.attr('data-copy-b64', btoa(unescape(encodeURIComponent(data.summary))));
                    $panel.find('.voice-call-summary-card .voice-call-detail-box__header').append($copyBtn);
                }

                if (data.transcript && !$transcriptHeaderActions.find('.voice-call-transcript-copy-btn').length) {
                    var $transcriptCopy = $('<button type="button" class="voice-call-copy-btn voice-call-transcript-copy-btn"></button>')
                        .attr('title', @json(translate('Copy')))
                        .html('<span class="material-icons" aria-hidden="true">content_copy</span>');
                    $transcriptCopy.attr('data-copy-b64', btoa(unescape(encodeURIComponent(data.transcript))));
                    $transcriptHeaderActions.append($transcriptCopy);
                }

                bindFollowupCopyButtons($panel);
            }

            bindFollowupDetailToggles();
            bindChangeHistoryRowHighlights();
            bindFollowupCopyButtons($('.lead-followup-history-table'));

            function renderInitialCallTranscriptPanel($panel, data) {
                var summaryText = data.summary || @json(translate('No_call_summary_available'));
                $panel.find('.initial-call-recording-summary').text(summaryText);
                $panel.find('.initial-call-transcription-card .voice-call-extracted-body > p.text-muted').first().text(summaryText);

                var transcriptHtml = buildTranscriptHtml(data.transcript || '');
                var $transcriptCard = $panel.find('.voice-call-detail-box').last();
                $transcriptCard.find('.card-body')
                    .removeClass('p-3')
                    .addClass('p-0')
                    .html('<div class="voice-call-transcript initial-call-recording-transcript-wrap">' + transcriptHtml + '</div>');

                var $meta = $panel.find('.initial-call-transcript-meta');
                $meta.removeClass('d-none').text(
                    @json(translate('Transcribed_by')) + ' ' + @json(translate('Google_Gemini_AI'))
                    + (data.transcribed_at ? ' · ' + formatTranscribedAt(data.transcribed_at) : '')
                );

                $panel.find('.js-transcribe-initial-call-recording[data-has-transcript="0"]').remove();

                var transcribeUrl = String($panel.data('transcribe-url') || '');
                if (!$panel.find('.js-transcribe-initial-call-recording[data-force="1"]').length && data.transcript && transcribeUrl !== '') {
                    var $regenerateBtn = $('<button type="button" class="btn btn-sm btn-outline-secondary js-transcribe-initial-call-recording"></button>')
                        .attr('data-lead-id', $panel.data('lead-id'))
                        .attr('data-url', transcribeUrl)
                        .attr('data-force', '1')
                        .attr('data-has-transcript', '1')
                        .text(@json(translate('Regenerate')));
                    $panel.find('.initial-call-transcription-card .voice-call-detail-box__header').append($regenerateBtn);
                }

                var $transcriptHeaderActions = $transcriptCard.find('.voice-call-detail-box__header .d-flex.align-items-center.gap-1');
                $transcriptHeaderActions.find('.js-transcribe-initial-call-recording[data-has-transcript="0"]').remove();

                if (data.summary && !$panel.find('.voice-call-summary-card .voice-call-copy-btn').length) {
                    var $copyBtn = $('<button type="button" class="voice-call-copy-btn"></button>')
                        .attr('title', @json(translate('Copy')))
                        .html('<span class="material-icons" aria-hidden="true">content_copy</span>');
                    $copyBtn.attr('data-copy-b64', btoa(unescape(encodeURIComponent(data.summary))));
                    $panel.find('.voice-call-summary-card .voice-call-detail-box__header').append($copyBtn);
                }

                if (data.transcript && !$transcriptHeaderActions.find('.voice-call-transcript-copy-btn').length) {
                    var $transcriptCopy = $('<button type="button" class="voice-call-copy-btn voice-call-transcript-copy-btn"></button>')
                        .attr('title', @json(translate('Copy')))
                        .html('<span class="material-icons" aria-hidden="true">content_copy</span>');
                    $transcriptCopy.attr('data-copy-b64', btoa(unescape(encodeURIComponent(data.transcript))));
                    $transcriptHeaderActions.append($transcriptCopy);
                }

                bindFollowupCopyButtons($panel);
            }

            function bindInitialCallRecordingToggles() {
                $(document).off('click.initialCallRecording', '.initial-call-recording-toggle')
                    .on('click.initialCallRecording', '.initial-call-recording-toggle', function () {
                        var $btn = $(this);
                        var $inline = $btn.closest('.initial-call-recording-section').find('.voice-call-details-inline').first();
                        if (!$inline.length) {
                            return;
                        }

                        var isHidden = $inline.hasClass('d-none');
                        $inline.toggleClass('d-none', !isHidden);
                        $btn.attr('aria-expanded', isHidden ? 'true' : 'false');
                        $btn.text(isHidden ? @json(translate('Hide')) : @json(translate('View')));

                        if (isHidden) {
                            bindFollowupCopyButtons($inline);
                        } else {
                            pauseFollowupRecordings($inline);
                        }
                    });
            }

            bindInitialCallRecordingToggles();
            bindFollowupCopyButtons($('.initial-call-recording-section'));

            $(document).on('click', '.js-transcribe-initial-call-recording', function () {
                var $btn = $(this);
                var leadId = $btn.data('lead-id');
                var url = $btn.data('url');
                var force = String($btn.data('force')) === '1';
                var $panel = $('#initial-call-transcript-panel-' + leadId);
                var csrfToken = $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val();

                var originalHtml = $btn.html();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>' + @json(translate('Transcribing')));

                $.ajax({
                    url: url,
                    method: 'POST',
                    data: {
                        _token: csrfToken,
                        force: force ? '1' : '0'
                    }
                }).done(function (response) {
                    if (!response || !response.success) {
                        toastr.error((response && response.message) ? response.message : @json(translate('Failed_to_transcribe_recording')));
                        return;
                    }

                    renderInitialCallTranscriptPanel($panel, response);

                    if (force || !response.from_cache) {
                        toastr.success(response.message || @json(translate('Recording_transcribed_successfully')));
                    }
                }).fail(function (xhr) {
                    var message = @json(translate('Failed_to_transcribe_recording'));
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }
                    toastr.error(message);
                }).always(function () {
                    $btn.prop('disabled', false).html(originalHtml);
                });
            });

            $(document).on('click', '.js-transcribe-followup-recording', function () {
                var $btn = $(this);
                var followupId = $btn.data('followup-id');
                var url = $btn.data('url');
                var force = String($btn.data('force')) === '1';
                var $panel = $('#followup-transcript-panel-' + followupId);
                var csrfToken = $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val();

                var originalHtml = $btn.html();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>' + @json(translate('Transcribing')));

                $.ajax({
                    url: url,
                    method: 'POST',
                    data: {
                        _token: csrfToken,
                        force: force ? '1' : '0'
                    }
                }).done(function (response) {
                    if (!response || !response.success) {
                        toastr.error((response && response.message) ? response.message : @json(translate('Failed_to_transcribe_recording')));
                        return;
                    }

                    renderFollowupTranscriptPanel($panel, response);

                    if (force || !response.from_cache) {
                        toastr.success(response.message || @json(translate('Recording_transcribed_successfully')));
                    }
                }).fail(function (xhr) {
                    var message = @json(translate('Failed_to_transcribe_recording'));
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }
                    toastr.error(message);
                }).always(function () {
                    $btn.prop('disabled', false).html(originalHtml);
                });
            });
        })(jQuery);
    </script>
    <script>
        (function () {
            "use strict";
            var $customerModal = $('#leadCustomerModal');

            function getCustomerSelects() {
                return {
                    zone: $customerModal.find('[name="zone_id"]'),
                    category: $customerModal.find('[name="service_category"]'),
                    subcategory: $customerModal.find('[name="service_subcategory"]'),
                    service: $customerModal.find('[name="service_name"]'),
                    variant: $customerModal.find('[name="variant_key"]')
                };
            }

            function refreshCustomerCatalogSelect2($el) {
                if (!$el || !$el.length || !$.fn.select2) {
                    return;
                }
                var val = $el.val();
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.off('select2:select').select2('destroy');
                }
                var opts = { width: '100%' };
                if ($customerModal.length) {
                    opts.dropdownParent = $customerModal;
                }
                $el.select2(opts);
                if (val !== null && val !== undefined && String(val) !== '') {
                    $el.val(val).trigger('change.select2');
                }
            }

            function resetCategorySubcategoryService(s) {
                s = s || getCustomerSelects();
                s.category.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Category') }}', '', true, true)).trigger('change');
                s.subcategory.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Sub_Category') }}', '', true, true)).trigger('change');
                s.service.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Service') }}', '', true, true)).trigger('change');
                s.variant.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true)).trigger('change');
                refreshCustomerCatalogSelect2(s.category);
                refreshCustomerCatalogSelect2(s.subcategory);
                refreshCustomerCatalogSelect2(s.service);
                refreshCustomerCatalogSelect2(s.variant);
            }

            function loadCategories(onLoaded) {
                var s = getCustomerSelects();
                var zoneId = (s.zone.val() || '').toString().trim();
                if (!zoneId) {
                    resetCategorySubcategoryService(s);
                    if (onLoaded) onLoaded();
                    return;
                }
                s.category.prop('disabled', false).empty()
                    .append(new Option('{{ translate('Loading...') }}', '', true, true)).trigger('change');
                $.get('{{ route('admin.booking.service.ajax-get-categories') }}', { zone_id: zoneId }, function (res) {
                    s.category.empty().append(new Option('{{ translate('Select_Category') }}', '', true, true));
                    (res.content || []).forEach(function (c) {
                        s.category.append(new Option(c.name, c.id, false, false));
                    });
                    refreshCustomerCatalogSelect2(s.category);
                    if (onLoaded) onLoaded(); else s.category.trigger('change');
                });
                s.subcategory.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Sub_Category') }}', '', true, true)).trigger('change');
                s.service.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Service') }}', '', true, true)).trigger('change');
                s.variant.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true)).trigger('change');
                refreshCustomerCatalogSelect2(s.subcategory);
                refreshCustomerCatalogSelect2(s.service);
                refreshCustomerCatalogSelect2(s.variant);
            }

            function loadSubcategories(onLoaded) {
                var s = getCustomerSelects();
                var categoryId = (s.category.val() || '').toString().trim();
                if (!categoryId) {
                    s.subcategory.prop('disabled', true).empty()
                        .append(new Option('{{ translate('Select_Sub_Category') }}', '', true, true)).trigger('change');
                    s.service.prop('disabled', true).empty()
                        .append(new Option('{{ translate('Select_Service') }}', '', true, true)).trigger('change');
                    s.variant.prop('disabled', true).empty()
                        .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true)).trigger('change');
                    refreshCustomerCatalogSelect2(s.subcategory);
                    refreshCustomerCatalogSelect2(s.service);
                    refreshCustomerCatalogSelect2(s.variant);
                    if (onLoaded) onLoaded();
                    return;
                }
                s.subcategory.prop('disabled', false).empty()
                    .append(new Option('{{ translate('Loading...') }}', '', true, true)).trigger('change');
                $.get('{{ route('admin.booking.service.ajax-get-subcategories') }}', { category_id: categoryId }, function (res) {
                    s.subcategory.empty().append(new Option('{{ translate('Select_Sub_Category') }}', '', true, true));
                    (res.content || []).forEach(function (c) {
                        s.subcategory.append(new Option(c.name, c.id, false, false));
                    });
                    refreshCustomerCatalogSelect2(s.subcategory);
                    if (onLoaded) onLoaded(); else s.subcategory.trigger('change');
                });
                s.service.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Service') }}', '', true, true)).trigger('change');
                s.variant.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true)).trigger('change');
                refreshCustomerCatalogSelect2(s.service);
                refreshCustomerCatalogSelect2(s.variant);
            }

            function loadServices(onLoaded) {
                var s = getCustomerSelects();
                var subCategoryId = (s.subcategory.val() || '').toString().trim();
                var zoneId = (s.zone.val() || '').toString().trim();
                if (!subCategoryId || !zoneId) {
                    s.service.prop('disabled', true).empty()
                        .append(new Option('{{ translate('Select_Service') }}', '', true, true)).trigger('change');
                    s.variant.prop('disabled', true).empty()
                        .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true)).trigger('change');
                    refreshCustomerCatalogSelect2(s.service);
                    refreshCustomerCatalogSelect2(s.variant);
                    if (onLoaded) onLoaded();
                    return;
                }
                s.service.prop('disabled', false).empty()
                    .append(new Option('{{ translate('Loading...') }}', '', true, true)).trigger('change');
                $.get('{{ route('admin.booking.service.ajax-get-services') }}', { sub_category_id: subCategoryId, zone_id: zoneId }, function (res) {
                    s.service.empty()
                        .append(new Option('{{ translate('Select_Service_or_leave_for_custom') }}', '', true, true));
                    (res.content || []).forEach(function (c) {
                        s.service.append(new Option(c.name, c.id, false, false));
                    });
                    refreshCustomerCatalogSelect2(s.service);
                    if (onLoaded) onLoaded(); else s.service.trigger('change');
                });
                s.variant.prop('disabled', true).empty()
                    .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true)).trigger('change');
                refreshCustomerCatalogSelect2(s.variant);
            }

            function loadVariants(onLoaded) {
                var s = getCustomerSelects();
                var serviceId = (s.service.val() || '').toString().trim();
                var zoneId = (s.zone.val() || '').toString().trim();
                if (!serviceId || !zoneId) {
                    s.variant.prop('disabled', true).empty()
                        .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true)).trigger('change');
                    refreshCustomerCatalogSelect2(s.variant);
                    if (onLoaded) onLoaded();
                    return;
                }
                s.variant.prop('disabled', false).empty()
                    .append(new Option('{{ translate('Loading...') }}', '', true, true)).trigger('change');
                $.get('{{ route('admin.booking.service.ajax-get-variant') }}', { service_id: serviceId, zone_id: zoneId }, function (response) {
                    s.variant.empty()
                        .append(new Option('{{ translate('Select_Service_Variant') }}', '', true, true));
                    if (response.content && Array.isArray(response.content) && response.content.length > 0) {
                        response.content.forEach(function (variation) {
                            var label = variation.variant + ' — ' + variation.price;
                            s.variant.append(new Option(label, variation.variant_key, false, false));
                        });
                    }
                    refreshCustomerCatalogSelect2(s.variant);
                    if (onLoaded) onLoaded(); else s.variant.trigger('change');
                }).fail(function () {
                    s.variant.empty()
                        .append(new Option('{{ translate('Failed_to_load') }}', '', true, true)).trigger('change');
                    refreshCustomerCatalogSelect2(s.variant);
                    if (onLoaded) onLoaded();
                });
            }

            $('#leadCustomerModal').on('show.bs.modal', function () {
                var $modal = $(this);
                var s = getCustomerSelects();
                if (s.zone.length && !s.zone.hasClass('select2-hidden-accessible') && typeof initZoneTreeSelect2 === 'function') {
                    initZoneTreeSelect2(s.zone, { dropdownParent: $modal });
                }
                var editZone = $modal.data('editZone');
                var editCategory = $modal.data('editCategory');
                var editSubcategory = $modal.data('editSubcategory');
                var editService = $modal.data('editService');
                var editVariant = $modal.data('editVariant');
                if (editZone) {
                    window._customerModalPrefilling = true;
                    s.zone.val(String(editZone)).trigger('change');
                    loadCategories(function () {
                        if (editCategory) {
                            s.category.val(String(editCategory)).trigger('change');
                            refreshCustomerCatalogSelect2(s.category);
                        }
                        loadSubcategories(function () {
                            if (editSubcategory) {
                                s.subcategory.val(String(editSubcategory)).trigger('change');
                                refreshCustomerCatalogSelect2(s.subcategory);
                            }
                            loadServices(function () {
                                if (editService) {
                                    s.service.val(String(editService)).trigger('change');
                                    refreshCustomerCatalogSelect2(s.service);
                                }
                                loadVariants(function () {
                                    if (editVariant) {
                                        s.variant.val(String(editVariant)).trigger('change');
                                        refreshCustomerCatalogSelect2(s.variant);
                                    }
                                    window._customerModalPrefilling = false;
                                });
                            });
                        });
                    });
                } else {
                    resetCategorySubcategoryService(s);
                }
            });
            $('#leadCustomerModal').on('hidden.bs.modal', function () {
                window._customerModalPrefilling = false;
            });

            $('#leadCustomerModal').on('change', '[name="zone_id"]', function () {
                if (window._customerModalPrefilling) return;
                if (typeof window.loadZoneAreasForSelect === 'function') {
                    window.loadZoneAreasForSelect($('#lead-area-select'), [$(this).val()]);
                }
                loadCategories();
            });
            $('#leadCustomerModal').on('change', '[name="service_category"]', function () {
                if (window._customerModalPrefilling) return;
                loadSubcategories();
            });
            $('#leadCustomerModal').on('change', '[name="service_subcategory"]', function () {
                if (window._customerModalPrefilling) return;
                loadServices();
            });
            $('#leadCustomerModal').on('change', '[name="service_name"]', function () {
                if (window._customerModalPrefilling) return;
                loadVariants();
            });
        })();

        (function () {
            function syncLeadCancelFields($modal, statusName) {
                var $status = $modal.find('[name="' + statusName + '"]');
                var $fields = $modal.find('.js-lead-cancel-fields');
                if (!$status.length || !$fields.length) return;
                var baseType = ($status.find('option:selected').data('base-type') || '').toString();
                var isCancel = baseType === 'cancel';
                $fields.toggleClass('d-none', !isCancel);
                $fields.find('select, textarea').not('.js-reason-followup-option').prop('disabled', !isCancel);
                $fields.find('select').not('.js-reason-followup-option').prop('required', isCancel);
                $fields.find('.js-future-customer-reason').each(function () {
                    var optionSelect = document.getElementById(this.getAttribute('data-option-select'));
                    if (!isCancel) {
                        if (optionSelect) {
                            optionSelect.disabled = true;
                            optionSelect.required = false;
                        }
                        return;
                    }
                    if (window.applyFutureCustomerReasonFollowup) {
                        window.applyFutureCustomerReasonFollowup(this);
                    }
                });
            }

            $('#leadCustomerModal').on('show.bs.modal change', function (e) {
                if (e.type === 'change' && e.target && e.target.name !== 'customer_lead_status_id') return;
                syncLeadCancelFields($(this), 'customer_lead_status_id');
            });
            $('#leadProviderModal').on('show.bs.modal change', function (e) {
                if (e.type === 'change' && e.target && e.target.name !== 'provider_lead_status_id') return;
                syncLeadCancelFields($(this), 'provider_lead_status_id');
            });
        })();

        window.__leadBookingQuestions = @json($leadBookingQuestions ?? $leadBookedRequirements ?? null);
        (function () {
            var $actions = $('#lead-status-actions');
            var $confirmModal = $('#leadStatusConfirmModal');
            var $confirmDialog = $('#lead-status-confirm-dialog');
            var $confirmHead = $confirmModal.find('.lead-status-modal__head');
            var $confirmIcon = $('#lead-status-confirm-icon');
            var $confirmTitle = $('#leadStatusConfirmModalLabel');
            var $confirmSub = $('#lead-status-confirm-sub');
            var $confirmTo = $('#lead-status-confirm-to');
            var $confirmWarning = $('#lead-status-confirm-warning');
            var $confirmText = $('#lead-status-confirm-text');
            var $confirmBtn = $('#lead-status-confirm-btn');
            if (!$actions.length) return;

            var kind = ($actions.data('kind') || '').toString();
            var isCustomer = kind === 'customer';
            var isProvider = kind === 'provider';
            if (!isCustomer && !isProvider) return;

            var $cancelModal = isCustomer ? $('#customerCancelModal') : $('#providerCancelModal');
            var $cancelReason = isCustomer ? $('#customer-cancel-reason-id') : $('#provider-cancel-reason-id');
            var $cancelRemarks = isCustomer ? $('#customer-cancel-remarks') : $('#provider-cancel-remarks');
            var $cancelSaveBtn = isCustomer ? $('#customer-cancel-save-btn') : $('#provider-cancel-save-btn');
            var $holdModal = isCustomer ? $('#customerHoldModal') : $('#providerHoldModal');
            var $holdReason = isCustomer ? $('#customer-hold-reason-id') : $('#provider-hold-reason-id');
            var $holdSaveBtn = isCustomer ? $('#customer-hold-save-btn') : $('#provider-hold-save-btn');
            var statusUpdateUrl = isCustomer
                ? '{{ route('admin.lead.customer-status.update', $lead->id) }}'
                : '{{ route('admin.lead.provider-status.update', $lead->id) }}';
            var csrfToken = $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val();
            var currentStatusName = @json($statusCurrentName ?? '');
            var pendingStatus = null;
            var saving = false;

            function toastError(message) {
                if (typeof toastr !== 'undefined') toastr.error(message);
            }

            function toastSuccess(message) {
                if (typeof toastr !== 'undefined') toastr.success(message);
            }

            function isHoldName(name) {
                return String(name || '').toLowerCase().indexOf('hold') !== -1;
            }

            function initStatusSelect($el, $modal, extra) {
                if (!$el || !$el.length || !$.fn.select2) return;
                extra = extra || {};
                if ($el.data('select2')) {
                    $el.select2('destroy');
                }
                var opts = $.extend({
                    width: '100%',
                    minimumResultsForSearch: 0,
                    dropdownParent: $modal
                }, extra);
                $el.select2(opts);
            }

            function initModalSelects($modal) {
                if (!$modal || !$modal.length) return;
                $modal.find('select.js-select, select.js-future-customer-reason, select.js-reason-followup-option').each(function () {
                    var $el = $(this);
                    if ($el.hasClass('js-select-manual') || $el.hasClass('zone-tree-select') || $el.hasClass('lead-area-select')) {
                        return;
                    }
                    if ($el.prop('disabled') && !$el.hasClass('js-reason-followup-option')) {
                        return;
                    }
                    initStatusSelect($el, $modal, {
                        placeholder: $el.data('placeholder') || undefined,
                        allowClear: !!$el.data('allow-clear')
                    });
                });
            }

            function applyConfirmChrome(status) {
                var baseType = (status.baseType || 'pending').toString();
                var hold = isHoldName(status.name);
                $confirmHead.removeClass('lead-status-modal__head--danger lead-status-modal__head--hold lead-status-modal__head--success');
                $confirmDialog.removeClass('modal-lg modal-dialog-scrollable');
                $confirmText.removeClass('d-none');
                $confirmTo.text(status.name ? ' → ' + status.name : '');

                if (hold) {
                    $confirmHead.addClass('lead-status-modal__head--hold');
                    $confirmIcon.text('pause_circle');
                    $confirmTitle.text('Put on hold');
                    $confirmSub.text('Pause this lead until it is ready to continue');
                    $confirmWarning.text('The lead stays open, but it will leave the active pending queue.');
                    $confirmText.text('Put this lead on hold?');
                    $confirmBtn.text('Put on hold');
                    return;
                }
                $confirmIcon.text(baseType === 'pending' ? 'restart_alt' : 'task_alt');
                $confirmTitle.text(status.name ? ('Mark as ' + status.name) : '{{ translate('are_you_sure') }}?');
                $confirmSub.text('Review this status change before saving');
                $confirmWarning.text('');
                $confirmText.text('{{ translate('want_to_update_status') }}' + (status.name ? ' — ' + status.name : ''));
                $confirmBtn.text(status.name ? ('Mark as ' + status.name) : '{{ translate('Yes') }}');
            }

            function providerCancelNeedsService() {
                var reasonText = $cancelReason.length ? $.trim($cancelReason.find('option:selected').text()) : '';
                return reasonText === 'Service not provided by us';
            }

            function syncProviderCancelServiceField() {
                var needsService = providerCancelNeedsService();
                $('#provider-cancel-service-wrap').toggleClass('d-none', !needsService);
                if (!needsService) $('#provider-cancel-service').val('');
            }

            function syncProviderCancelSave() {
                if (!isProvider || !$cancelSaveBtn.length) return;
                var reasonId = $cancelReason.length ? ($cancelReason.val() || '').toString().trim() : '';
                var optionEl = document.getElementById('provider-cancel-reason-id-option');
                var needsOption = !!(optionEl && !optionEl.disabled);
                var optionId = optionEl ? (optionEl.value || '').toString().trim() : '';
                var serviceOk = !providerCancelNeedsService() || !!$.trim($('#provider-cancel-service').val() || '');
                $cancelSaveBtn.prop('disabled', !(reasonId && (!needsOption || optionId) && serviceOk));
            }

            function openHoldModal() {
                if (isCustomer && typeof window.resetCustomerHoldForm === 'function') {
                    window.resetCustomerHoldForm();
                }
                if (!isCustomer && typeof window.resetProviderHoldForm === 'function') {
                    window.resetProviderHoldForm();
                }
                if ($holdReason.length) {
                    $holdReason.val('');
                    if ($holdReason.data('select2')) $holdReason.trigger('change.select2');
                    if (window.applyFutureCustomerReasonFollowup) {
                        window.applyFutureCustomerReasonFollowup($holdReason.get(0));
                    }
                }
                if ($holdModal.length) {
                    leadShowModal($holdModal);
                }
            }

            function prefillPriceDisagreeCancel() {
                var modalEl = document.getElementById('customerCancelModal');
                if (!modalEl || modalEl.getAttribute('data-price-disagree') !== '1') return false;
                var reasonId = (modalEl.getAttribute('data-price-reason-id') || '').toString();
                if (!reasonId || !$cancelReason.length) return false;
                $cancelReason.val(reasonId);
                if ($cancelReason.data('select2')) $cancelReason.trigger('change.select2');
                if (window.applyFutureCustomerReasonFollowup) {
                    window.applyFutureCustomerReasonFollowup($cancelReason.get(0));
                }
                var quote = (modalEl.getAttribute('data-quoted-price') || '').toString();
                var note = (modalEl.getAttribute('data-customer-note') || '').toString();
                var quotedBy = (modalEl.getAttribute('data-quoted-by') || '').toString();
                var discussion = (modalEl.getAttribute('data-discussion-mode') || '').toString();
                if (quote) $('#lp-cancel-quote').val(quote);
                if (quotedBy) {
                    $('#lp-cancel-quoted-by').val(quotedBy);
                    if ($('#lp-cancel-quoted-by').data('select2')) $('#lp-cancel-quoted-by').trigger('change.select2');
                }
                if (discussion) {
                    $('#lp-cancel-discussion').val(discussion);
                    if ($('#lp-cancel-discussion').data('select2')) $('#lp-cancel-discussion').trigger('change.select2');
                }
                if (modalEl.getAttribute('data-budget-unknown') === '1') {
                    $('#lp-cancel-budget-unknown').prop('checked', true).trigger('change');
                }
                if ($cancelRemarks.length && note) {
                    $cancelRemarks.val(note);
                }
                $('#customerCancelModalSub').text('The customer did not agree to the quote');
                $('#customerCancelModalWarning').text('The quote and what the customer said are already saved. Choose which price was too high, then finish the remaining cancel checks.');
                return true;
            }

            function openCancelModal() {
                if (typeof window.resetCustomerCancelForm === 'function') {
                    window.resetCustomerCancelForm();
                }
                if ($cancelReason.length) {
                    $cancelReason.val('');
                    if ($cancelReason.data('select2')) $cancelReason.trigger('change.select2');
                    if (window.applyFutureCustomerReasonFollowup) {
                        window.applyFutureCustomerReasonFollowup($cancelReason.get(0));
                    }
                }
                if ($cancelRemarks.length) {
                    $cancelRemarks.val('');
                }
                $('#customerCancelModalSub').text('First choose why this lead is being cancelled');
                $('#customerCancelModalWarning').text('This closes the lead. Start with the reason, then add only the details that apply.');
                prefillPriceDisagreeCancel();
                if (isProvider) {
                    $('#provider-cancel-service').val('');
                    syncProviderCancelServiceField();
                    syncProviderCancelSave();
                } else if (typeof window.syncCustomerCancelSave === 'function') {
                    window.syncCustomerCancelSave();
                }
                if ($cancelModal.length) {
                    leadShowModal($cancelModal);
                }
            }

            window.openCustomerCancelModal = openCancelModal;

            function performStatusUpdate(status, cancelReasonId, cancelRemarks, workflowConfirmed, cancelOptionId, holdPayload) {
                if (!status || saving) return;
                var baseType = (status.baseType || 'pending').toString();
                var hold = isHoldName(status.name);
                saving = true;
                $confirmBtn.prop('disabled', true);
                if ($cancelSaveBtn.length) $cancelSaveBtn.prop('disabled', true);
                if ($holdSaveBtn.length) $holdSaveBtn.prop('disabled', true);

                var data = { _token: csrfToken };
                holdPayload = holdPayload || {};
                if (isCustomer) {
                    data.customer_lead_status_id = status.id || null;
                    data.cancellation_reason_id = baseType === 'cancel' ? (cancelReasonId || null) : null;
                    data.cancellation_reason_option_id = baseType === 'cancel' ? (cancelOptionId || null) : null;
                    data.cancellation_remarks = baseType === 'cancel' ? (cancelRemarks || null) : null;
                    if (hold) {
                        data.hold_reason_id = holdPayload.reasonId || null;
                        data.hold_reason_option_id = holdPayload.optionId || null;
                        data.hold_remarks = holdPayload.remarks || null;
                        data.hold_followup_at = holdPayload.followupAt || null;
                        data.hold_answers = holdPayload.answers || null;
                    }
                    data.progress_quoted_price = baseType === 'cancel' ? ($('#lp-cancel-quote').val() || null) : null;
                    data.progress_customer_budget = baseType === 'cancel' ? ($('#lp-cancel-budget').val() || null) : null;
                    data.progress_budget_unknown = baseType === 'cancel' && $('#lp-cancel-budget-unknown').is(':checked') ? 1 : 0;
                    data.progress_discussion_mode = baseType === 'cancel' ? ($('#lp-cancel-discussion').val() || null) : null;
                    data.progress_quoted_by = baseType === 'cancel' ? ($('#lp-cancel-quoted-by').val() || null) : null;
                    data.progress_second_provider_checked = baseType === 'cancel' ? ($('#lp-cancel-second-provider').val() || null) : null;
                    data.progress_fee_type = baseType === 'cancel' ? ($('#lp-cancel-fee-type').val() || null) : null;
                    data.progress_fee_amount = baseType === 'cancel' ? ($('#lp-cancel-fee-amount').val() || null) : null;
                    data.progress_competitor_name = baseType === 'cancel' ? ($('#lp-cancel-competitor').val() || null) : null;
                    data.progress_cancel_detail = baseType === 'cancel' ? ($('#lp-cancel-parts').val() || null) : null;
                    data.progress_customer_needed_at = baseType === 'cancel' ? ($('#lp-cancel-needed-at').val() || null) : null;
                    data.progress_slot_offered_at = baseType === 'cancel' ? ($('#lp-cancel-slot-at').val() || null) : null;
                    if (baseType === 'cancel' && typeof window.collectCustomerCancelCapture === 'function') {
                        var extraCancel = window.collectCustomerCancelCapture();
                        if (extraCancel.progress_quoted_price) data.progress_quoted_price = extraCancel.progress_quoted_price;
                        data.progress_cancel_answers = extraCancel.progress_cancel_answers;
                        data.progress_provider_attempts = extraCancel.progress_provider_attempts;
                    }
                    data.workflow_confirmed = workflowConfirmed ? 1 : 0;
                } else {
                    data.provider_lead_status_id = status.id || null;
                    data.provider_cancellation_reason_id = baseType === 'cancel' ? (cancelReasonId || null) : null;
                    data.provider_cancellation_reason_option_id = baseType === 'cancel' ? (cancelOptionId || null) : null;
                    data.provider_cancellation_remarks = baseType === 'cancel' ? (cancelRemarks || null) : null;
                    data.provider_cancellation_service = baseType === 'cancel' ? ($.trim($('#provider-cancel-service').val() || '') || null) : null;
                    if (hold) {
                        data.provider_hold_reason_id = holdPayload.reasonId || null;
                        data.provider_hold_reason_option_id = holdPayload.optionId || null;
                        data.provider_hold_remarks = holdPayload.remarks || null;
                        data.hold_followup_at = holdPayload.followupAt || null;
                        data.hold_answers = holdPayload.answers || null;
                    }
                }

                $.ajax({
                    url: statusUpdateUrl,
                    type: 'PUT',
                    data: data,
                    success: function (res) {
                        if (res && res.success) {
                            if ($cancelModal.length) leadHideModal($cancelModal);
                            if ($holdModal.length) leadHideModal($holdModal);
                            if ($confirmModal.length) leadHideModal($confirmModal);
                            window.location.reload();
                            return;
                        }
                        saving = false;
                        $confirmBtn.prop('disabled', false);
                        if ($cancelSaveBtn.length) {
                            if (typeof window.syncCustomerCancelSave === 'function') window.syncCustomerCancelSave();
                            else $cancelSaveBtn.prop('disabled', false);
                        }
                        if ($holdSaveBtn.length) $holdSaveBtn.prop('disabled', false);
                    },
                    error: function (xhr) {
                        saving = false;
                        $confirmBtn.prop('disabled', false);
                        if ($cancelSaveBtn.length) {
                            if (typeof window.syncCustomerCancelSave === 'function') window.syncCustomerCancelSave();
                            else $cancelSaveBtn.prop('disabled', false);
                        }
                        if ($holdSaveBtn.length) $holdSaveBtn.prop('disabled', false);
                        var res = xhr.responseJSON || {};
                        toastError(res.message || '{{ translate('Failed_to_update') }}');
                    }
                });
            }

            function maybeGateStatusUpdate(status, cancelReasonId, cancelRemarks, cancelOptionId, holdPayload) {
                performStatusUpdate(status, cancelReasonId, cancelRemarks, false, cancelOptionId, holdPayload);
            }

            $actions.on('click', '.lead-status-pill', function () {
                var $btn = $(this);
                pendingStatus = {
                    id: ($btn.data('status-id') || '').toString(),
                    name: ($btn.data('status-name') || '').toString(),
                    baseType: ($btn.data('base-type') || 'pending').toString()
                };
                if (pendingStatus.baseType === 'cancel') {
                    openCancelModal();
                    return;
                }
                if (isHoldName(pendingStatus.name)) {
                    openHoldModal();
                    return;
                }
                applyConfirmChrome(pendingStatus);
                if ($confirmModal.length) {
                    leadShowModal($confirmModal);
                }
            });

            if ($confirmBtn.length) {
                $confirmBtn.on('click', function () {
                    if (!pendingStatus) return;
                    maybeGateStatusUpdate(pendingStatus, null, null, null);
                });
            }

            if ($holdSaveBtn.length) {
                $holdSaveBtn.on('click', function () {
                    if (!pendingStatus || !isHoldName(pendingStatus.name)) return;
                    var reasonId = $holdReason.length ? ($holdReason.val() || '').toString().trim() : '';
                    if (!reasonId) {
                        toastError('Choose why this lead is being put on hold.');
                        return;
                    }
                    var optionEl = document.getElementById(isCustomer ? 'customer-hold-reason-id-option' : 'provider-hold-reason-id-option');
                    var optionId = optionEl && !optionEl.disabled ? (optionEl.value || '').toString().trim() : '';
                    if (optionEl && !optionEl.disabled && !optionId) {
                        toastError('Choose which of these happened.');
                        return;
                    }
                    var capture = isCustomer
                        ? (typeof window.collectCustomerHoldCapture === 'function' ? window.collectCustomerHoldCapture() : {})
                        : (typeof window.collectProviderHoldCapture === 'function' ? window.collectProviderHoldCapture() : {});
                    maybeGateStatusUpdate(pendingStatus, null, null, null, {
                        reasonId: reasonId,
                        optionId: optionId,
                        remarks: capture.remarks || '',
                        followupAt: capture.hold_followup_at || '',
                        answers: capture.hold_answers || ''
                    });
                });
            }

            if ($cancelSaveBtn.length) {
                $cancelSaveBtn.on('click', function () {
                    if (!pendingStatus || pendingStatus.baseType !== 'cancel') return;
                    var reasonId = $cancelReason.length ? ($cancelReason.val() || '').toString().trim() : '';
                    if (!reasonId) {
                        toastError((isCustomer ? '{{ translate('Customer_cancellation_reasons') }}' : '{{ translate('Provider_cancellation_reasons') }}') + ' {{ translate('is_required') }}');
                        return;
                    }
                    var optionEl = document.getElementById(isCustomer ? 'customer-cancel-reason-id-option' : 'provider-cancel-reason-id-option');
                    var optionId = optionEl && !optionEl.disabled ? (optionEl.value || '').toString().trim() : '';
                    if (optionEl && !optionEl.disabled && !optionId) {
                        toastError('{{ translate('Select_the_follow_up_for_this_reason') }}');
                        return;
                    }
                    var remarks = $cancelRemarks.length ? ($cancelRemarks.val() || '').toString() : '';
                    maybeGateStatusUpdate(pendingStatus, reasonId, remarks, optionId);
                });
            }

            $holdModal.on('shown.bs.modal', function () {
                initModalSelects($holdModal);
                var optionEl = document.getElementById(isCustomer ? 'customer-hold-reason-id-option' : 'provider-hold-reason-id-option');
                if (optionEl && !optionEl.disabled) {
                    initStatusSelect($(optionEl), $holdModal, { placeholder: optionEl.getAttribute('data-placeholder') || 'Select' });
                }
            });
            $(document).on('change select2:select select2:clear', isCustomer ? '#customer-hold-reason-id' : '#provider-hold-reason-id', function () {
                var optionEl = document.getElementById(isCustomer ? 'customer-hold-reason-id-option' : 'provider-hold-reason-id-option');
                setTimeout(function () {
                    if (optionEl && !optionEl.disabled) {
                        initStatusSelect($(optionEl), $holdModal, { placeholder: optionEl.getAttribute('data-placeholder') || 'Select' });
                    }
                }, 0);
            });

            $cancelModal.on('shown.bs.modal', function () {
                initModalSelects($cancelModal);
                var optionEl = document.getElementById(isCustomer ? 'customer-cancel-reason-id-option' : 'provider-cancel-reason-id-option');
                if (optionEl && !optionEl.disabled) {
                    initStatusSelect($(optionEl), $cancelModal, { placeholder: optionEl.getAttribute('data-placeholder') || 'Select' });
                }
                if (isProvider) {
                    syncProviderCancelServiceField();
                    syncProviderCancelSave();
                }
            });
            $(document).on('change select2:select select2:clear', isCustomer ? '#customer-cancel-reason-id' : '#provider-cancel-reason-id', function () {
                var optionEl = document.getElementById(isCustomer ? 'customer-cancel-reason-id-option' : 'provider-cancel-reason-id-option');
                setTimeout(function () {
                    if (optionEl && !optionEl.disabled) {
                        initStatusSelect($(optionEl), $cancelModal, { placeholder: optionEl.getAttribute('data-placeholder') || 'Select' });
                    }
                    if (isProvider) {
                        syncProviderCancelServiceField();
                        syncProviderCancelSave();
                    }
                }, 0);
            });
            $(document).on('input change', '#provider-cancel-service', function () {
                if (isProvider) syncProviderCancelSave();
            });
            $(document).on('change select2:select select2:clear', isCustomer ? '#customer-cancel-reason-id-option' : '#provider-cancel-reason-id-option', function () {
                if (isProvider) syncProviderCancelSave();
            });
        })();

        (function () {
            var $modal = $('#leadCreateBookingModal');
            var $continueBtn = $('#lead-create-booking-continue-btn');
            if (!$modal.length) return;

            var csrfToken = $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val();
            var saveUrl = '{{ route('admin.lead.booking-questions.update', $lead->id) }}';
            var createContext = @json(!empty($inModal) ? 'lead_modal' : 'lead');
            var questions = window.__leadBookingQuestions || { items: [], missing: [], values: {} };
            var askedFields = {};
            var prefilling = false;
            var saving = false;
            var pendingCreateUrl = null;
            var pendingTargetTop = false;
            var focusedOnce = false;

            function toastError(message) {
                if (typeof toastr !== 'undefined') toastr.error(message);
            }

            function values() {
                return questions.values || {};
            }

            function missingKeys() {
                return (questions.missing || []).map(function (item) { return item.key; });
            }

            function indianPhoneMissing() {
                return missingKeys().indexOf('indian_phone') !== -1;
            }

            function indianPhoneDigits() {
                var digits = (($('#lead-booked-indian-phone').val() || '').toString().replace(/\D+/g, ''));
                if (digits.length === 12 && digits.indexOf('91') === 0) digits = digits.slice(2);
                if (digits.length === 11 && digits.indexOf('0') === 0) digits = digits.slice(1);
                return digits;
            }

            function indianPhoneValid() {
                return /^[6-9]\d{9}$/.test(indianPhoneDigits());
            }

            function otherMissingBesidesIndian() {
                return (questions.missing || []).filter(function (item) {
                    return item && item.key !== 'indian_phone';
                });
            }

            function syncIndianPhoneField() {
                var show = indianPhoneMissing();
                $('#lead-booked-indian-wrap').toggleClass('d-none', !show);
                if (show && values().indian_booking_phone && !$('#lead-booked-indian-phone').val()) {
                    $('#lead-booked-indian-phone').val(values().indian_booking_phone);
                }
            }

            function quoteEntered() {
                return (($('#lead-booked-quote').val() || '').toString().trim() !== '');
            }

            function priceQuotedYes() {
                return $('#lead-booked-price-quoted-yes').is(':checked');
            }

            function priceAgreedYes() {
                return $('#lead-booked-price-agreed-yes').is(':checked');
            }

            function priceAgreedNo() {
                return $('#lead-booked-price-agreed-no').is(':checked');
            }

            function providerSelected() {
                return (($('#lead-booked-provider').val() || '').toString().trim() !== '');
            }

            function providerName() {
                var $select = $('#lead-booked-provider');
                if ($select.data('select2')) {
                    var data = $select.select2('data')[0];
                    if (data) return (data.name || data.text || '').toString().trim();
                }
                return (($('#lead-booked-provider-name').val() || $select.find('option:selected').text() || '')).toString().trim();
            }

            function initSelect($el, extra) {
                if (!$el || !$el.length || !$.fn.select2) return;
                extra = extra || {};
                if ($el.data('select2')) $el.select2('destroy');
                $el.select2($.extend({
                    width: '100%',
                    minimumResultsForSearch: 0,
                    dropdownParent: $modal
                }, extra));
            }

            function initModalSelects() {
                $modal.find('select.js-select').each(function () {
                    var $el = $(this);
                    if ($el.hasClass('js-select-manual') || $el.hasClass('zone-tree-select') || $el.hasClass('lead-area-select')) return;
                    initSelect($el);
                });
            }

            function fillableMissingItems() {
                return (questions.missing || []).filter(function (item) {
                    return item && item.fillable;
                });
            }

            function captureAskedFields() {
                askedFields = {};
                var items = questions.items || [];
                if (!items.length) {
                    ['zone', 'area', 'category', 'subcategory', 'datetime', 'job_text', 'urgency', 'discussion_mode'].forEach(function (key) {
                        askedFields[key] = true;
                    });
                    return;
                }
                items.forEach(function (item) {
                    if (item && !item.ok) askedFields[item.key] = true;
                });
                if (askedFields.zone) askedFields.area = true;
                if (askedFields.category) askedFields.subcategory = true;
                if (questions.progress_ready) askedFields.price_quoted = true;
                if (askedFields.price_quoted || askedFields.quoted_price || askedFields.price_agreed || askedFields.customer_price_note) {
                    askedFields.quoted_price = true;
                }
            }

            function fieldVisible(key) {
                if (key === 'price_quoted') {
                    return !!questions.progress_ready;
                }
                if (key === 'quoted_price') {
                    return !!questions.progress_ready && priceQuotedYes();
                }
                if (key === 'price_agreed') {
                    return priceQuotedYes() && quoteEntered() && (!!askedFields[key] || !!questions.progress_ready);
                }
                if (key === 'customer_price_note') {
                    return priceQuotedYes() && quoteEntered() && priceAgreedNo();
                }
                if (key === 'urgency' || key === 'discussion_mode' || key === 'available_provider') {
                    return !!askedFields[key] && !!questions.progress_ready;
                }
                return !!askedFields[key];
            }

            function syncFieldVisibility() {
                $('#lead-booked-fields [data-booked-field]').each(function () {
                    var key = $(this).attr('data-booked-field');
                    $(this).toggleClass('d-none', !fieldVisible(key));
                });
                $('#lead-booked-fields [data-booked-field]:not(.d-none) select').each(function () {
                    var $el = $(this);
                    if ($el.data('select2')) $el.next('.select2-container').css('width', '100%');
                });
                var $areaLabel = $('#lead-booked-fields [data-booked-field="area"] .form-label').first();
                if ($areaLabel.length && !$areaLabel.find('.text-danger').length) {
                    $areaLabel.append(' <span class="text-danger">*</span>');
                }
            }

            function hideCreateBookingModal() {
                var modalEl = document.getElementById('leadCreateBookingModal');
                if (!modalEl || typeof bootstrap === 'undefined') return;
                var instance = bootstrap.Modal.getInstance(modalEl);
                if (instance) instance.hide();
            }

            function scrollPageTo(el) {
                if (!el) return;
                var top = el.getBoundingClientRect().top + (window.pageYOffset || document.documentElement.scrollTop || 0) - 90;
                window.scrollTo(0, Math.max(0, top));
                document.documentElement.scrollTop = Math.max(0, top);
            }

            function goToAvailableProviderField() {
                var modalEl = document.getElementById('leadCreateBookingModal');
                var openProvider = function () {
                    var root = document.getElementById('lead-progress');
                    var stepBtn = root ? root.querySelector('[data-lp-step="find_provider"]') : null;
                    if (stepBtn) stepBtn.click();
                    var form = document.getElementById('lp-add-provider') || root;
                    scrollPageTo(form);
                    window.setTimeout(function () {
                        var select = document.querySelector('#lp-add-provider [data-lp-provider-select]');
                        if (!select) return;
                        if (window.jQuery && window.jQuery(select).data('select2')) {
                            window.jQuery(select).select2('open');
                            return;
                        }
                        select.focus();
                    }, 180);
                };
                if (modalEl && modalEl.classList.contains('show')) {
                    modalEl.addEventListener('hidden.bs.modal', openProvider, { once: true });
                    hideCreateBookingModal();
                    return;
                }
                openProvider();
            }

            function focusFirstAskedField() {
                if (focusedOnce) return;
                var $wrap = $('#lead-booked-fields [data-booked-field]').not('.d-none').first();
                if (!$wrap.length) return;
                focusedOnce = true;
                var $choice = $wrap.find('input[type="checkbox"]').first();
                if ($choice.length) {
                    $choice.trigger('focus');
                    return;
                }
                var $input = $wrap.find('input:not([type="hidden"]):not([type="checkbox"]), textarea').filter(':visible').first();
                if ($input.length) {
                    $input.trigger('focus');
                    return;
                }
                var select = $wrap.find('select').get(0);
                if (select) select.focus();
            }

            function formIncomplete() {
                if (!($('#lead-booked-zone').val() || '').toString().trim()) return 'Zone';
                if (!($('#lead-booked-area').val() || '').toString().trim()) return 'Area';
                if (!($('#lead-booked-category').val() || '').toString().trim()) return 'Category';
                if (!($('#lead-booked-subcategory').val() || '').toString().trim()) return 'Sub Category';
                if (!($('#lead-booked-datetime').val() || '').toString().trim()) return 'Estimated Date Time of Service';
                if (!($('#lead-booked-job').val() || '').toString().trim()) return 'Job details';
                if (questions.progress_ready) {
                    if (!($('#lead-booked-urgency').val() || '').toString().trim()) return 'Urgency';
                    if (!($('#lead-booked-discussion').val() || '').toString().trim()) return 'Did the customer and provider talk about the job?';
                    if (!$('#lead-booked-price-quoted-yes').is(':checked') && !$('#lead-booked-price-quoted-no').is(':checked')) {
                        return 'Has the price been quoted?';
                    }
                    if (!priceQuotedYes()) {
                        return 'The price is not quoted yet. Enter the quote, then ask whether the customer agreed.';
                    }
                    if (!quoteEntered()) return 'Quoted price';
                    if (!priceAgreedYes() && !priceAgreedNo()) return 'Did the customer agree to this price?';
                    if (priceAgreedNo()) {
                        if (!($('#lead-booked-customer-said').val() || '').toString().trim()) {
                            return 'What did the customer say?';
                        }
                        return 'The customer did not agree to the price. Keep negotiating, or cancel the lead.';
                    }
                    if (missingKeys().indexOf('available_provider') !== -1) {
                        return 'Available provider';
                    }
                }
                return '';
            }

            function fillableIncomplete() {
                var incomplete = formIncomplete();
                return incomplete === 'Available provider' ? '' : incomplete;
            }

            function renderChecks() {
                $continueBtn.prop('disabled', !!formIncomplete() || saving);
                syncFieldVisibility();
                syncProviderExtra();
            }

            function saveBookingQuestions(onSaved, options) {
                options = options || {};
                if (saving) return;
                saving = true;
                $continueBtn.prop('disabled', true);
                var payload = collectDetails();
                if (options.allowIncomplete) payload.allow_incomplete = 1;
                $.ajax({
                    url: saveUrl,
                    type: 'PUT',
                    data: payload,
                    success: function (res) {
                        saving = false;
                        if (res && res.booking_questions) {
                            questions = res.booking_questions;
                            window.__leadBookingQuestions = res.booking_questions;
                            captureAskedFields();
                        }
                        onSaved(res || {});
                    },
                    error: function (xhr) {
                        saving = false;
                        var res = xhr.responseJSON || {};
                        if (res.booking_questions) {
                            questions = res.booking_questions;
                            window.__leadBookingQuestions = res.booking_questions;
                            captureAskedFields();
                        }
                        renderChecks();
                        toastError(res.message || 'Fill the missing booking details.');
                    }
                });
            }

            function zoneId() {
                return ($('#lead-booked-zone').val() || values().zone_id || '').toString().trim();
            }

            function categoryId() {
                return ($('#lead-booked-category').val() || values().service_category || '').toString().trim();
            }

            function loadCategories(onLoaded) {
                var $category = $('#lead-booked-category');
                var $sub = $('#lead-booked-subcategory');
                var selectedZone = zoneId();
                if (!selectedZone) {
                    $category.prop('disabled', true).empty().append(new Option('{{ translate('Select_Category') }}', '', true, true));
                    $sub.prop('disabled', true).empty().append(new Option('{{ translate('Select_Sub_Category') }}', '', true, true));
                    initSelect($category);
                    initSelect($sub);
                    if (onLoaded) onLoaded();
                    return;
                }
                $category.prop('disabled', false).empty().append(new Option('{{ translate('Loading...') }}', '', true, true));
                $.get('{{ route('admin.booking.service.ajax-get-categories') }}', { zone_id: selectedZone }, function (res) {
                    $category.empty().append(new Option('{{ translate('Select_Category') }}', '', true, true));
                    (res.content || []).forEach(function (c) {
                        $category.append(new Option(c.name, c.id, false, false));
                    });
                    var selected = values().service_category || $category.data('selected') || '';
                    if (selected) $category.val(String(selected));
                    initSelect($category);
                    if (onLoaded) onLoaded();
                });
            }

            function loadSubcategories(onLoaded) {
                var $sub = $('#lead-booked-subcategory');
                var selectedCategory = categoryId();
                if (!selectedCategory) {
                    $sub.prop('disabled', true).empty().append(new Option('{{ translate('Select_Sub_Category') }}', '', true, true));
                    initSelect($sub);
                    if (onLoaded) onLoaded();
                    return;
                }
                $sub.prop('disabled', false).empty().append(new Option('{{ translate('Loading...') }}', '', true, true));
                $.get('{{ route('admin.booking.service.ajax-get-subcategories') }}', { category_id: selectedCategory }, function (res) {
                    $sub.empty().append(new Option('{{ translate('Select_Sub_Category') }}', '', true, true));
                    (res.content || []).forEach(function (c) {
                        $sub.append(new Option(c.name, c.id, false, false));
                    });
                    var selected = values().service_subcategory || '';
                    if (selected) $sub.val(String(selected));
                    initSelect($sub);
                    if (onLoaded) onLoaded();
                });
            }

            function initProviderSelect() {
                var $provider = $('#lead-booked-provider');
                if (!$provider.length) return;
                initSelect($provider, {
                    tags: true,
                    placeholder: $provider.data('placeholder') || 'Search or type a provider',
                    allowClear: true,
                    ajax: {
                        url: '{{ route('admin.lead.search-providers') }}',
                        dataType: 'json',
                        delay: 200,
                        data: function (params) { return { q: params.term || '' }; },
                        processResults: function (data) {
                            return {
                                results: (data.results || []).map(function (row) {
                                    return { id: row.id, text: row.text, name: row.name || row.text };
                                })
                            };
                        }
                    },
                    createTag: function (params) {
                        var term = (params.term || '').toString().trim();
                        return term ? { id: term, text: term, name: term, newTag: true } : null;
                    }
                });
            }

            function filterBookedCallLogs() {
                var select = document.getElementById('lead-booked-call-ref');
                if (!select) return;
                var id = ($('#lead-booked-provider').val() || '').toString();
                var name = providerName();
                if (id && !/^[0-9a-f-]{36}$/i.test(id)) {
                    name = name || id;
                    id = '';
                }
                var visible = 0;
                Array.prototype.forEach.call(select.options, function (opt) {
                    if (!opt.value) {
                        opt.hidden = false;
                        return;
                    }
                    var ids = String(opt.getAttribute('data-provider-id') || '').split(',').filter(Boolean);
                    var optName = String(opt.getAttribute('data-provider-name') || '');
                    var ok = (id && ids.indexOf(id) !== -1)
                        || (name && optName && optName.toLowerCase() === name.toLowerCase());
                    opt.hidden = !ok;
                    opt.disabled = !ok;
                    if (ok) visible += 1;
                });
                if (select.value && select.selectedOptions[0] && select.selectedOptions[0].hidden) {
                    select.value = '';
                }
                $('#lead-booked-call-empty').toggleClass('d-none', visible > 0);
                if ($('#lead-booked-call-ref').data('select2')) {
                    $('#lead-booked-call-ref').trigger('change.select2');
                }
            }

            function discussionNotNeeded() {
                return ($('#lead-booked-discussion').val() || '').toString() === 'not_needed';
            }

            function syncProviderExtra() {
                var ready = providerSelected() && missingKeys().indexOf('available_provider') !== -1;
                $('#lead-booked-provider-extra').toggleClass('d-none', !ready);
                if (ready && discussionNotNeeded() && !($('#lead-booked-contact-method').val() || '').toString().trim()) {
                    $('#lead-booked-contact-method').val('not_contacted').trigger('change.select2');
                }
                var method = ($('#lead-booked-contact-method').val() || '').toString();
                $('#lead-booked-contact-call').toggleClass('d-none', method !== 'call');
                $('#lead-booked-contact-other').toggleClass('d-none', method !== 'other');
                var usingProof = !!($('#lead-booked-proof-id').val() || '').toString().trim();
                $('#lead-booked-other-new').toggleClass('d-none', usingProof);
                if (ready) filterBookedCallLogs();
                $('#lead-booked-provider-name').val(providerName());
            }

            function providerFormIncomplete() {
                if (missingKeys().indexOf('available_provider') === -1) return '';
                if (!providerSelected()) return 'Available provider';
                if (!($('#lead-booked-contact-method').val() || '').toString().trim()) return 'How was the provider contacted?';
                var method = ($('#lead-booked-contact-method').val() || '').toString();
                if (method === 'call' && !($('#lead-booked-call-ref').val() || '').toString().trim()) return 'Call log';
                if (method === 'other') {
                    var proofId = ($('#lead-booked-proof-id').val() || '').toString().trim();
                    if (!proofId) {
                        if (!($('#lead-booked-other-channel').val() || '').toString().trim()) return 'How';
                        var fileInput = document.getElementById('lead-booked-other-file');
                        if (!fileInput || !fileInput.files || !fileInput.files.length) return 'Proof';
                    }
                }
                if (!($('#lead-booked-next-available').val() || '').toString().trim()) return 'When can they come for this job?';
                return '';
            }

            function saveAvailableProvider() {
                var fd = new FormData();
                var id = ($('#lead-booked-provider').val() || '').toString();
                var name = providerName();
                if (id && /^[0-9a-f-]{36}$/i.test(id)) fd.append('provider_id', id);
                fd.append('provider_name', name || id);
                fd.append('response', 'available');
                fd.append('contact_method', ($('#lead-booked-contact-method').val() || '').toString());
                fd.append('next_available_at', ($('#lead-booked-next-available').val() || '').toString());
                if (($('#lead-booked-contact-method').val() || '') === 'call') {
                    fd.append('call_ref', ($('#lead-booked-call-ref').val() || '').toString());
                } else if (($('#lead-booked-contact-method').val() || '') === 'other') {
                    var proofId = ($('#lead-booked-proof-id').val() || '').toString().trim();
                    if (proofId) fd.append('proof_id', proofId);
                    else {
                        fd.append('channel', ($('#lead-booked-other-channel').val() || '').toString());
                        fd.append('contacted_who', name || id);
                        var fileInput = document.getElementById('lead-booked-other-file');
                        if (fileInput && fileInput.files && fileInput.files[0]) fd.append('file', fileInput.files[0]);
                    }
                }
                fd.append('_token', csrfToken);
                saving = true;
                $continueBtn.prop('disabled', true);
                $.ajax({
                    url: '{{ route('admin.lead.progress.attempts.store', $lead->id) }}',
                    type: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    success: function () {
                        saving = false;
                        if (questions.missing) {
                            questions.missing = questions.missing.filter(function (item) { return item.key !== 'available_provider'; });
                        }
                        if (questions.items) {
                            questions.items.forEach(function (item) {
                                if (item.key === 'available_provider') item.ok = true;
                            });
                        }
                        saveBookingQuestions(function (res) {
                            if (typeof toastr !== 'undefined') toastr.success('Available provider saved.');
                            renderChecks();
                            if (res && res.booking_questions && res.booking_questions.ready) {
                                $continueBtn.prop('disabled', false);
                            }
                        }, { allowIncomplete: true });
                    },
                    error: function (xhr) {
                        saving = false;
                        renderChecks();
                        var res = xhr.responseJSON || {};
                        toastError(res.message || 'Could not save the available provider.');
                    }
                });
            }

            function prepareModal() {
                questions = window.__leadBookingQuestions || questions || { items: [], missing: [], values: {} };
                captureAskedFields();
                focusedOnce = false;
                var current = values();
                if (current.estimated_service_at) $('#lead-booked-datetime').val(current.estimated_service_at);
                if (current.service_description) $('#lead-booked-job').val(current.service_description);
                if (current.urgency) $('#lead-booked-urgency').val(current.urgency);
                if (current.discussion_mode) $('#lead-booked-discussion').val(current.discussion_mode);
                if (current.quoted_price) $('#lead-booked-quote').val(current.quoted_price);
                else $('#lead-booked-quote').val('');
                $('#lead-booked-price-quoted-yes').prop('checked', !current.no_quote);
                $('#lead-booked-price-quoted-no').prop('checked', !!current.no_quote);
                $('#lead-booked-price-agreed-yes').prop('checked', !!current.price_agreed);
                $('#lead-booked-price-agreed-no').prop('checked', !current.price_agreed && !!(current.customer_price_note || '').toString().trim());
                $('#lead-booked-customer-said').val(current.customer_price_note || '');
                if (!$('#lead-booked-next-available').val() && current.estimated_service_at) {
                    $('#lead-booked-next-available').val(current.estimated_service_at);
                }

                prefilling = true;
                var $zone = $('#lead-booked-zone');
                if ($zone.length && typeof window.initZoneTreeSelect2 === 'function') {
                    window.initZoneTreeSelect2($zone, { dropdownParent: $modal, minimumResultsForSearch: 0 });
                    if (current.zone_id) $zone.val(String(current.zone_id)).trigger('change.select2');
                }
                var $area = $('#lead-booked-area');
                if ($area.length) {
                    initSelect($area, {
                        tags: true,
                        placeholder: $area.data('placeholder') || '',
                        allowClear: true
                    });
                    if (typeof window.loadZoneAreasForSelect === 'function' && zoneId()) {
                        window.loadZoneAreasForSelect($area, [zoneId()]);
                    }
                    if (current.area_id) $area.val(String(current.area_id)).trigger('change.select2');
                }
                initModalSelects();
                initProviderSelect();
                loadCategories(function () {
                    loadSubcategories(function () {
                        prefilling = false;
                        renderChecks();
                        focusFirstAskedField();
                    });
                });
            }

            function collectDetails() {
                var quotedYes = priceQuotedYes();
                return {
                    _token: csrfToken,
                    zone_id: $('#lead-booked-zone').val() || null,
                    area_id: $('#lead-booked-area').val() || null,
                    service_category: $('#lead-booked-category').val() || null,
                    service_subcategory: $('#lead-booked-subcategory').val() || null,
                    estimated_service_at: $('#lead-booked-datetime').val() || null,
                    service_description: ($('#lead-booked-job').val() || '').toString(),
                    progress_urgency: $('#lead-booked-urgency').val() || null,
                    progress_discussion_mode: $('#lead-booked-discussion').val() || null,
                    progress_price_quoted: quotedYes ? 1 : 0,
                    progress_no_quote: quotedYes ? 0 : 1,
                    progress_quoted_price: quotedYes ? (($('#lead-booked-quote').val() || '').toString().trim() || null) : null,
                    progress_price_agreed: quotedYes && priceAgreedYes() ? 1 : 0,
                    progress_customer_price_note: quotedYes && priceAgreedNo() ? (($('#lead-booked-customer-said').val() || '').toString().trim() || null) : null,
                    indian_booking_phone: indianPhoneMissing() ? (indianPhoneDigits() || null) : null,
                    context: createContext,
                    in_modal: createContext === 'lead_modal' ? 1 : 0
                };
            }

            function goToCreate(url) {
                if (pendingTargetTop) window.top.location.href = url;
                else window.location.href = url;
            }

            function bookingStepLabel(step) {
                return ({
                    qualify: 'Qualify',
                    find_provider: 'Find provider',
                    provider_discussion: 'Discussion',
                    price_negotiation: 'Price',
                    confirm_booking: 'Confirm booking'
                })[step] || 'Lead progress';
            }

            function bookingSavedValue(item) {
                var values = questions.values || {};
                if (item.key === 'quoted_price' && values.quoted_price) return '₹' + values.quoted_price;
                if (item.key === 'urgency' && values.urgency) {
                    return ({ same_day: 'Same day', next_day: 'Next day', this_week: 'This week', flexible: 'Flexible' })[values.urgency] || values.urgency;
                }
                if (item.key === 'discussion_mode' && values.discussion_mode) {
                    return ({
                        relayed: 'Relayed by staff',
                        conference: 'Conference call',
                        direct_call: 'Direct call',
                        site_visit: 'Site visit',
                        not_needed: 'Customer will book without talking'
                    })[values.discussion_mode] || values.discussion_mode.replace(/_/g, ' ');
                }
                if (item.key === 'job_text' && values.service_description) return values.service_description;
                if (item.key === 'datetime' && values.estimated_service_at) return values.estimated_service_at.replace('T', ' ');
                return 'Saved';
            }

            function renderBookingGate() {
                questions = window.__leadBookingQuestions || questions || { items: [], missing: [], values: {}, ready: false };
                var missing = questions.missing || [];
                var items = questions.items || [];
                var saved = items.filter(function (item) { return item && item.ok; });
                var $list = $('#lead-booking-gate-list').empty();
                var $saved = $('#lead-booking-gate-saved').empty();
                var copy = 'Finish the missing lead steps, then create the booking.';
                if (!missing.length) {
                    copy = 'This lead is ready for booking.';
                } else if (missing.length === 1 && missing[0].key === 'indian_phone') {
                    copy = 'This lead uses a foreign number. Enter an Indian mobile number to create the booking.';
                } else if (missing.some(function (item) { return item.key === 'indian_phone'; })) {
                    copy = 'This lead uses a foreign number. Enter an Indian mobile number, then finish the remaining booking details.';
                } else if (missing.length === 1 && missing[0].key === 'confirmation_amount') {
                    copy = 'Collect the booking confirmation amount, then create the booking.';
                } else if (missing.some(function (item) { return item.key === 'price_agreed'; })) {
                    copy = 'The customer has not agreed the price yet. Keep negotiating, or cancel the lead.';
                }
                syncIndianPhoneField();
                $('#lead-booking-gate-copy').text(copy);
                $('#lead-booking-gate-count').text(missing.length ? (missing.length + ' still needed') : 'Ready');
                var preferred = ['job_text', 'quoted_price', 'discussion_mode', 'datetime', 'urgency', 'available_provider'];
                saved.sort(function (a, b) {
                    var ai = preferred.indexOf(a.key);
                    var bi = preferred.indexOf(b.key);
                    return (ai === -1 ? 99 : ai) - (bi === -1 ? 99 : bi);
                }).slice(0, 6).forEach(function (item) {
                    var $chip = $('<div class="lead-booking-gate__saved-item"></div>');
                    $chip.append($('<span></span>').text(item.label || item.key));
                    $chip.append($('<strong></strong>').text(bookingSavedValue(item)));
                    $saved.append($chip);
                });
                $saved.toggleClass('d-none', !saved.length);
                var grouped = {};
                missing.forEach(function (item) {
                    if (item && item.key === 'indian_phone') return;
                    var step = item.step || 'qualify';
                    grouped[step] = grouped[step] || [];
                    grouped[step].push(item);
                });
                Object.keys(grouped).forEach(function (step) {
                    var $group = $('<div class="lead-booking-gate__group"></div>');
                    $group.append($('<div class="lead-booking-gate__group-title"></div>').text(bookingStepLabel(step)));
                    grouped[step].forEach(function (item) {
                        var $row = $('<div class="lead-booking-gate__item"></div>');
                        $row.append($('<div></div>').append($('<strong></strong>').text(item.label || item.key)).append($('<span></span>').text('Save this on the ' + bookingStepLabel(item.step) + ' step')));
                        $row.append($('<span class="lead-booking-gate__step"></span>').text(bookingStepLabel(item.step)));
                        $group.append($row);
                    });
                    $list.append($group);
                });
                var firstStep = missing[0] && missing[0].step ? missing[0].step : '';
                if (indianPhoneMissing() && !otherMissingBesidesIndian().length) {
                    $continueBtn.prop('disabled', !indianPhoneValid()).text('Continue to booking');
                    $continueBtn.data('lp-goto-step', '');
                    $continueBtn.data('lp-save-indian', '1');
                    return;
                }
                $continueBtn.prop('disabled', false).text(firstStep ? ('Go to ' + bookingStepLabel(firstStep)) : 'Close');
                $continueBtn.data('lp-goto-step', firstStep);
                $continueBtn.data('lp-save-indian', indianPhoneMissing() ? '1' : '');
            }

            window.openLeadBookingQuestions = function (url, targetTop) {
                pendingCreateUrl = url || null;
                pendingTargetTop = !!targetTop;
                questions = window.__leadBookingQuestions || questions || { items: [], missing: [], values: {}, ready: false };
                if (questions.ready) {
                    goToCreate(url);
                    return;
                }
                renderBookingGate();
                if (typeof window.leadShowModal === 'function') window.leadShowModal($modal);
            };

            $('#lead-booked-record-provider').on('click', function () {
                var incomplete = fillableIncomplete();
                if (incomplete) {
                    toastError(incomplete + ' is required.');
                    focusedOnce = false;
                    focusFirstAskedField();
                    return;
                }
                var providerIncomplete = providerFormIncomplete();
                if (providerIncomplete) {
                    toastError(providerIncomplete + ' is required.');
                    return;
                }
                saveBookingQuestions(function () {
                    saveAvailableProvider();
                }, { allowIncomplete: true });
            });

            $continueBtn.on('click', function () {
                var goToStep = function () {
                    var step = ($continueBtn.data('lp-goto-step') || '').toString();
                    if (typeof window.leadHideModal === 'function') window.leadHideModal($modal);
                    else if (window.bootstrap) bootstrap.Modal.getInstance(document.getElementById('leadCreateBookingModal'))?.hide();
                    if (!step) return;
                    var stepBtn = document.querySelector('#lead-progress [data-lp-step="' + step + '"]');
                    if (stepBtn) stepBtn.click();
                    var panel = document.querySelector('#lead-progress [data-lp-step-panel="' + step + '"]');
                    if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (step === 'qualify') {
                        var customerModal = document.getElementById('leadCustomerModal');
                        if (customerModal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(customerModal).show();
                    }
                };
                if (($continueBtn.data('lp-save-indian') || '').toString() === '1') {
                    if (!indianPhoneValid()) {
                        toastError('Enter a valid 10-digit Indian mobile number.');
                        $('#lead-booked-indian-phone').trigger('focus');
                        return;
                    }
                    saveBookingQuestions(function (res) {
                        if (res && res.booking_questions && res.booking_questions.ready) {
                            goToCreate(res.create_url || pendingCreateUrl);
                            return;
                        }
                        renderBookingGate();
                        goToStep();
                    }, { allowIncomplete: otherMissingBesidesIndian().length > 0 });
                    return;
                }
                goToStep();
            });

            $modal.on('shown.bs.modal', renderBookingGate);
            $modal.on('input change', 'input, textarea, select', function () {
                if (prefilling) return;
                renderChecks();
                if (indianPhoneMissing() && !otherMissingBesidesIndian().length) {
                    $continueBtn.prop('disabled', !indianPhoneValid());
                }
            });
            $('#lead-booked-zone').on('change', function () {
                if (prefilling) return;
                if (questions.values) questions.values.zone_id = $(this).val() || '';
                if (typeof window.loadZoneAreasForSelect === 'function') {
                    window.loadZoneAreasForSelect($('#lead-booked-area'), [$(this).val()]);
                }
                loadCategories(function () {
                    loadSubcategories(renderChecks);
                });
            });
            $('#lead-booked-category').on('change', function () {
                if (prefilling) return;
                if (questions.values) questions.values.service_category = $(this).val() || '';
                if (questions.values) questions.values.service_subcategory = '';
                loadSubcategories(renderChecks);
            });
            $modal.on('change', 'input[name="lead_booked_price_quoted"], input[name="lead_booked_price_agreed"]', function () {
                if (prefilling) return;
                renderChecks();
            });
            $('#lead-booked-provider').on('change select2:select select2:clear', function () {
                if (prefilling) return;
                syncProviderExtra();
                renderChecks();
            });
            $('#lead-booked-contact-method, #lead-booked-proof-id, #lead-booked-call-ref').on('change select2:select select2:clear', function () {
                if (prefilling) return;
                syncProviderExtra();
                renderChecks();
            });
            $('#lead-booked-discussion').on('change select2:select select2:clear', function () {
                if (prefilling) return;
                if (discussionNotNeeded()) {
                    $('#lead-booked-contact-method').val('not_contacted').trigger('change.select2');
                }
                syncProviderExtra();
                renderChecks();
            });

            document.querySelectorAll('.js-lead-create-booking').forEach(function (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();
                    window.openLeadBookingQuestions(link.href, link.target === '_top');
                });
            });

            @if(session('open_booking_questions'))
            $(function () {
                window.openLeadBookingQuestions('{{ route('admin.booking.create-from-lead', ['lead' => $lead->id, 'context' => !empty($inModal) ? 'lead_modal' : 'lead', 'workflow_confirmed' => 1]) }}', {{ !empty($inModal) ? 'true' : 'false' }});
            });
            @endif
        })();

        @php
            $customerLeadTagsAll = ($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && isset($customerLeadTags))
                ? $customerLeadTags->map(function($t) { return ['id' => $t->id, 'name' => $t->name, 'color' => $t->color ?? '#0d6efd']; })->values()->all()
                : [];
        @endphp
        window.__customerLeadTagsAll = @json($customerLeadTagsAll);
        (function () {
            var $pills = $('#customer-lead-tags-pills');
            var $input = $('#customer-lead-tag-autocomplete');
            var $list = $('#customer-lead-tag-autocomplete-list');
            var $editBlock = $('#customer-lead-tags-edit-block');
            var $editBtn = $('#customer-lead-tags-edit-btn');
            var $doneBtn = $('#customer-lead-tags-done-btn');
            if (!$pills.length || !$input.length) return;
            var tagsEditMode = false;
            var customerTagsUpdateUrl = '{{ route('admin.lead.customer-tags.update', $lead->id) }}';
            var customerTagStoreUrl = '{{ route('admin.lead.customer-tag.store') }}';
            var csrfToken = $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val();
            var allTags = (typeof window.__customerLeadTagsAll !== 'undefined' && Array.isArray(window.__customerLeadTagsAll)) ? window.__customerLeadTagsAll.slice() : [];

            function getCurrentTagsFromPills() {
                var tags = [];
                $pills.find('.customer-lead-tag-pill').each(function () {
                    tags.push({
                        id: $(this).data('tag-id'),
                        name: $(this).data('tag-name') || $(this).text().trim(),
                        color: $(this).data('tag-color') || '#0d6efd'
                    });
                });
                return tags;
            }
            function getCurrentTagIds() {
                return $pills.find('.customer-lead-tag-pill').map(function () { return String($(this).data('tag-id')); }).get();
            }
            function getAvailableTags(query) {
                var currentIds = getCurrentTagIds();
                var q = (query || '').toLowerCase().trim();
                return allTags.filter(function (t) {
                    if (currentIds.indexOf(String(t.id)) !== -1) return false;
                    return !q || (t.name || '').toLowerCase().indexOf(q) !== -1;
                });
            }
            function renderPills(tags, withRemoveButton) {
                var html = '';
                tags.forEach(function (t) {
                    html += '<span class="tag customer-lead-tag-pill" style="background-color: ' + (t.color || '#0d6efd') + '; color: #fff;" data-tag-id="' + t.id + '" data-tag-name="' + (t.name || '') + '" data-tag-color="' + (t.color || '#0d6efd') + '">' + (t.name || '');
                    if (withRemoveButton) {
                        html += '<button type="button" class="btn btn-link p-0 m-0 ms-1 border-0 bg-transparent text-white opacity-75 customer-lead-tag-remove" style="font-size: 14px;" title="{{ translate('Remove') }}" aria-label="{{ translate('Remove') }}">&times;</button>';
                    }
                    html += '</span>';
                });
                $pills.html(html);
            }
            function showSuggestions(tags, queryForNew) {
                $list.empty().addClass('d-none');
                var q = (queryForNew || '').trim();
                var hasExact = q && tags.some(function (t) { return (t.name || '').toLowerCase() === q.toLowerCase(); });
                tags.forEach(function (t) {
                    $list.append($('<a href="#" class="list-group-item list-group-item-action list-group-item-light py-2 customer-lead-tag-suggestion" data-tag-id="' + t.id + '">').css('border-left', '3px solid ' + (t.color || '#0d6efd')).text(t.name));
                });
                if (q && !hasExact) {
                    $list.append($('<a href="#" class="list-group-item list-group-item-action py-2 customer-lead-tag-create-new" data-create-name="' + (q || '').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '">').html('<span class="text-primary">+ {{ translate('Add') }} &quot;' + (q || '').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '&quot; {{ translate('as_new_tag') }}</span>'));
                }
                if (tags.length || (q && !hasExact)) $list.removeClass('d-none');
            }
            function hideSuggestions() {
                $list.addClass('d-none').empty();
            }
            function addTagById(tagId, successCb) {
                var ids = getCurrentTagIds();
                if (ids.indexOf(String(tagId)) !== -1) { if (successCb) successCb(); return; }
                ids.push(String(tagId));
                $.ajax({
                    url: customerTagsUpdateUrl,
                    type: 'PUT',
                    data: { _token: csrfToken, tag_ids: ids },
                    success: function (res) {
                        if (res && res.success && res.tags) {
                            renderPills(res.tags, true);
                            $input.val('');
                            hideSuggestions();
                            if (typeof successCb === 'function') successCb();
                            if (typeof toastr !== 'undefined') toastr.success('{{ translate('Tags_updated') }}');
                        }
                    },
                    error: function () {
                        if (typeof toastr !== 'undefined') toastr.error('{{ translate('Failed_to_update') }}');
                    }
                });
            }
            function createTagAndAdd(name, successCb) {
                $.ajax({
                    url: customerTagStoreUrl,
                    type: 'POST',
                    data: { _token: csrfToken, name: name, color: '#0d6efd' },
                    success: function (res) {
                        if (res && res.success && res.tag) {
                            allTags.push(res.tag);
                            addTagById(res.tag.id, successCb);
                        }
                    },
                    error: function () {
                        if (typeof toastr !== 'undefined') toastr.error('{{ translate('Failed_to_update') }}');
                    }
                });
            }

            $input.on('input focus', function () {
                var q = $input.val();
                showSuggestions(getAvailableTags(q), q);
            });
            $input.on('keydown', function (e) {
                if (e.key === 'Escape') { hideSuggestions(); $input.blur(); return; }
                if (e.key !== 'Enter') return;
                e.preventDefault();
                var val = $input.val().trim();
                if (!val) { hideSuggestions(); return; }
                var available = getAvailableTags(val);
                var exact = available.filter(function (t) { return (t.name || '').toLowerCase() === val.toLowerCase(); })[0];
                if (exact) {
                    addTagById(exact.id);
                } else {
                    createTagAndAdd(val);
                }
            });
            $list.on('click', '.customer-lead-tag-suggestion', function (e) {
                e.preventDefault();
                var id = $(this).data('tag-id');
                addTagById(id);
            });
            $list.on('click', '.customer-lead-tag-create-new', function (e) {
                e.preventDefault();
                var name = $(this).data('create-name');
                if (name) createTagAndAdd(name);
            });
            $(document).on('click', function (e) {
                if ($input[0] !== e.target && $list[0] !== e.target && !$.contains($list[0], e.target) && !$.contains($input[0], e.target)) {
                    hideSuggestions();
                }
            });
            $pills.on('click', '.customer-lead-tag-remove', function (e) {
                e.preventDefault();
                var $pill = $(this).closest('.customer-lead-tag-pill');
                var tagId = $pill.data('tag-id');
                var ids = getCurrentTagIds().filter(function (id) { return id !== String(tagId); });
                $.ajax({
                    url: customerTagsUpdateUrl,
                    type: 'PUT',
                    data: { _token: csrfToken, tag_ids: ids },
                    success: function (res) {
                        if (res && res.success && res.tags) {
                            renderPills(res.tags, true);
                            if (typeof toastr !== 'undefined') toastr.success('{{ translate('Tags_updated') }}');
                        }
                    },
                    error: function () {
                        if (typeof toastr !== 'undefined') toastr.error('{{ translate('Failed_to_update') }}');
                    }
                });
            });

            $editBtn.on('click', function () {
                tagsEditMode = true;
                $editBlock.removeClass('d-none');
                $editBtn.addClass('d-none');
                $doneBtn.removeClass('d-none');
                renderPills(getCurrentTagsFromPills(), true);
            });
            $doneBtn.on('click', function () {
                tagsEditMode = false;
                $editBlock.addClass('d-none');
                $editBtn.removeClass('d-none');
                $doneBtn.addClass('d-none');
                $input.val('');
                hideSuggestions();
                renderPills(getCurrentTagsFromPills(), false);
            });
        })();

        (function () {
            const providerZoneSelect = $('#provider-zone-select');
            const providerCategorySelect = $('#provider-category-select');
            const providerSubcategorySelect = $('#provider-subcategory-select');
            const categoriesUrl = '{{ route("admin.booking.service.ajax-get-categories") }}';
            const subcategoriesUrl = '{{ route("admin.booking.service.ajax-get-subcategories") }}';

            function destroySelect2($el) {
                if ($el.length && $el.hasClass('select2-hidden-accessible')) {
                    $el.off('select2:select').select2('destroy');
                }
            }

            function initProviderZoneSelect() {
                destroySelect2(providerZoneSelect);
                if (typeof initZoneTreeSelect2 === 'function') {
                    initZoneTreeSelect2(providerZoneSelect, {
                        placeholder: '{{ translate("Select_Zone") }}',
                        closeOnSelect: false
                    });
                } else {
                    providerZoneSelect.select2({
                        width: '100%',
                        placeholder: '{{ translate("Select_Zone") }}',
                        closeOnSelect: false
                    });
                }
            }

            function initProviderCategorySelect() {
                destroySelect2(providerCategorySelect);
                providerCategorySelect.addClass('js-select');
                if (typeof initSelect2 === 'function') {
                    initSelect2(providerCategorySelect);
                }
            }

            function initProviderSubcategorySelect() {
                destroySelect2(providerSubcategorySelect);
                providerSubcategorySelect.addClass('js-select');
                if (typeof initSelect2 === 'function') {
                    initSelect2(providerSubcategorySelect);
                }
            }

            function providerSelectedZoneIds() {
                const v = providerZoneSelect.val();
                if (Array.isArray(v)) {
                    return v.filter(Boolean);
                }
                return v ? [v] : [];
            }

            function loadProviderCategories(onLoaded) {
                if (typeof onLoaded !== 'function') {
                    onLoaded = undefined;
                }
                const zoneIds = providerSelectedZoneIds();
                providerCategorySelect.empty().append(new Option('{{ translate("Select_Category") }}', '', true, true)).prop('disabled', !zoneIds.length);
                providerSubcategorySelect.empty().append(new Option('{{ translate("Select_Sub_Category") }}', '', true, true)).prop('disabled', true);
                destroySelect2(providerCategorySelect);
                destroySelect2(providerSubcategorySelect);
                if (!zoneIds.length) {
                    providerCategorySelect.removeClass('js-select');
                    providerSubcategorySelect.removeClass('js-select');
                    if (onLoaded) onLoaded();
                    return;
                }
                $.get(categoriesUrl, { zone_ids: zoneIds }).done(function (res) {
                    const list = (res && res.content) ? res.content : (res && res.data ? res.data : (Array.isArray(res) ? res : []));
                    list.forEach(function (item) {
                        providerCategorySelect.append(new Option(item.name || item.category_name, item.id, false, false));
                    });
                    initProviderCategorySelect();
                    if (onLoaded) onLoaded();
                }).fail(function () {
                    providerCategorySelect.append(new Option('{{ translate("Failed_to_load") }}', '', true, true));
                    initProviderCategorySelect();
                    if (onLoaded) onLoaded();
                });
            }

            function loadProviderSubcategories(onLoaded) {
                if (typeof onLoaded !== 'function') {
                    onLoaded = undefined;
                }
                const categoryId = providerCategorySelect.val();
                providerSubcategorySelect.empty().append(new Option('{{ translate("Select_Sub_Category") }}', '', true, true)).prop('disabled', !categoryId);
                destroySelect2(providerSubcategorySelect);
                if (!categoryId) {
                    providerSubcategorySelect.removeClass('js-select');
                    if (onLoaded) onLoaded();
                    return;
                }
                $.get(subcategoriesUrl, { category_id: categoryId }).done(function (res) {
                    const list = (res && res.content) ? res.content : (res && res.data ? res.data : (Array.isArray(res) ? res : []));
                    list.forEach(function (item) {
                        providerSubcategorySelect.append(new Option(item.name || item.category_name, item.id, false, false));
                    });
                    initProviderSubcategorySelect();
                    if (onLoaded) onLoaded();
                }).fail(function () {
                    providerSubcategorySelect.append(new Option('{{ translate("Failed_to_load") }}', '', true, true));
                    initProviderSubcategorySelect();
                    if (onLoaded) onLoaded();
                });
            }

            providerZoneSelect.on('change', function () {
                loadProviderCategories();
                if (typeof window.loadZoneAreasForSelect === 'function') {
                    window.loadZoneAreasForSelect($('#provider-area-select'), providerSelectedZoneIds());
                }
            });
            providerCategorySelect.on('change', function () {
                loadProviderSubcategories();
            });

            $('#leadProviderModal').on('show.bs.modal', function () {
                const $modal = $(this);
                let editZoneIds = [];
                try {
                    editZoneIds = JSON.parse($modal.attr('data-edit-zone-ids') || '[]') || [];
                } catch (e) {
                    editZoneIds = [];
                }
                if (!Array.isArray(editZoneIds)) {
                    editZoneIds = [];
                }
                providerZoneSelect.val(editZoneIds);
                initProviderZoneSelect();

                const editCategory = $modal.data('editCategory');
                const editSubcategory = $modal.data('editSubcategory');
                loadProviderCategories(function () {
                    if (editCategory) {
                        providerCategorySelect.val(editCategory);
                        initProviderCategorySelect();
                        loadProviderSubcategories(function () {
                            if (editSubcategory) {
                                providerSubcategorySelect.val(editSubcategory);
                                initProviderSubcategorySelect();
                            }
                        });
                    }
                });
            });
        })();

        (function () {
            const bulkUrl = '{{ route("admin.lead.checklist.update.bulk", $lead->id) }}';
            const token = '{{ csrf_token() }}';
            let pendingProofRow = null;

            function getCard() {
                return $('#provider-checklist-card');
            }

            function checklistRows(card) {
                return card.find('tbody tr[data-item-id]');
            }

            function setRowState(row, isDone) {
                const doneVal = isDone ? '1' : '0';
                row.attr('data-is-done', doneVal);
                row.data('is-done', doneVal);
                const chip = row.find('.provider-checklist-status .chip').first();
                const toggle = row.find('.provider-checklist-toggle').first();
                toggle.prop('checked', !!isDone);
                if (!isDone) {
                    row.attr('data-provider-id', '');
                    row.find('.provider-checklist-proof').empty();
                }
                if (isDone) {
                    chip.removeClass('chip--primary').addClass('chip--success').text('{{ translate("Done") }}');
                } else {
                    chip.removeClass('chip--success').addClass('chip--primary').text('{{ translate("Pending") }}');
                }
            }

            function previousRowsDone(row) {
                let ok = true;
                row.prevAll('tr[data-item-id]').each(function () {
                    if ($(this).attr('data-is-done') !== '1') {
                        ok = false;
                    }
                });
                return ok;
            }

            function refreshToggleLocks(card) {
                const editing = card.hasClass('is-editing');
                checklistRows(card).each(function () {
                    const row = $(this);
                    const toggle = row.find('.provider-checklist-toggle').first();
                    const canToggle = editing && previousRowsDone(row);
                    toggle.prop('disabled', !canToggle);
                    toggle.attr('title', canToggle ? '' : '{{ translate("Complete_this_step_in_order") }}');
                });
            }

            function refreshUpdateButton(card) {
                let dirty = false;
                let missingProof = false;
                checklistRows(card).each(function () {
                    const row = $(this);
                    if (row.attr('data-is-done') !== row.attr('data-initial-done')
                        || (row.attr('data-provider-id') || '') !== (row.attr('data-initial-provider-id') || '')) {
                        dirty = true;
                    }
                    if (row.attr('data-requires-provider') === '1' && row.attr('data-is-done') === '1' && !(row.attr('data-provider-id') || '')) {
                        missingProof = true;
                    }
                });
                card.find('#provider-checklist-update-btn').prop('disabled', !dirty || missingProof);
            }

            function exitEditMode(card) {
                card.removeClass('is-editing');
                card.find('.provider-checklist-toggle').prop('disabled', true);
                card.find('#provider-checklist-edit-btn').removeClass('d-none');
                card.find('.provider-checklist-edit-only').addClass('d-none');
                card.find('#provider-checklist-update-btn').prop('disabled', true);
            }

            function enterEditMode(card) {
                card.addClass('is-editing');
                card.find('#provider-checklist-edit-btn').addClass('d-none');
                card.find('.provider-checklist-edit-only').removeClass('d-none');
                refreshToggleLocks(card);
                refreshUpdateButton(card);
            }

            function proofModal() {
                return $('#providerChecklistProofModal');
            }

            function matchedProvider(card) {
                return {
                    id: String(card.data('matched-provider-id') || ''),
                    name: String(card.data('matched-provider-name') || ''),
                    phone: String(card.data('matched-provider-phone') || ''),
                    url: String(card.data('matched-provider-url') || '')
                };
            }

            function openProofModal(card, row) {
                pendingProofRow = row;
                const match = matchedProvider(card);
                const found = !!match.id;
                card.find('#provider-checklist-proof-found').toggleClass('d-none', !found);
                card.find('#provider-checklist-proof-missing').toggleClass('d-none', found);
                card.find('#provider-checklist-matched-name').text(match.name);
                card.find('#provider-checklist-matched-phone').text(match.phone);
                const $link = card.find('#provider-checklist-matched-link');
                if ($link.length) {
                    $link.attr('href', match.url || '#');
                }
                card.find('#provider-checklist-proof-confirm').prop('disabled', !found);
                const modalEl = proofModal().get(0);
                if (modalEl && window.bootstrap?.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
                if (!found) {
                    toastr && toastr.error('{{ translate("No_matching_provider_found_for_this_lead") }}');
                }
            }

            function closeProofModal() {
                const modalEl = proofModal().get(0);
                if (modalEl && window.bootstrap?.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }
            }

            $(document).on('click', '#provider-checklist-edit-btn', function () {
                const card = $(this).closest('#provider-checklist-card');
                if (card.length) enterEditMode(card);
            });

            $(document).on('click', '#provider-checklist-cancel-btn', function () {
                const card = $(this).closest('#provider-checklist-card');
                if (!card.length) return;
                pendingProofRow = null;
                $.get(window.location.href).done(function (html) {
                    const $newChecklist = $(html).find('#provider-checklist-card');
                    if ($newChecklist.length) {
                        card.replaceWith($newChecklist);
                    } else {
                        exitEditMode(card);
                    }
                }).fail(function () {
                    exitEditMode(card);
                });
            });

            $(document).on('change', '.provider-checklist-toggle', function () {
                const toggle = $(this);
                if (toggle.prop('disabled')) return;
                const row = toggle.closest('tr');
                const card = row.closest('#provider-checklist-card');
                if (!row.length || !card.length || !card.hasClass('is-editing')) return;

                const wantsDone = toggle.prop('checked');
                if (wantsDone && !previousRowsDone(row)) {
                    toggle.prop('checked', false);
                    toastr && toastr.error('{{ translate("Complete_previous_checklist_items_first") }}');
                    return;
                }

                if (wantsDone && row.attr('data-requires-provider') === '1') {
                    toggle.prop('checked', false);
                    openProofModal(card, row);
                    return;
                }

                setRowState(row, wantsDone);
                if (!wantsDone) {
                    row.nextAll('tr[data-item-id]').each(function () {
                        setRowState($(this), false);
                    });
                }
                refreshToggleLocks(card);
                refreshUpdateButton(card);
            });

            $(document).on('click', '#provider-checklist-proof-confirm', function () {
                const card = getCard();
                const row = pendingProofRow;
                const match = matchedProvider(card);
                if (!card.length || !row || !row.length || !match.id) {
                    return;
                }
                row.attr('data-provider-id', match.id);
                setRowState(row, true);
                row.attr('data-provider-id', match.id);
                const proof = row.find('.provider-checklist-proof');
                if (proof.length) {
                    proof.html($('<span/>').text(match.name));
                }
                pendingProofRow = null;
                closeProofModal();
                refreshToggleLocks(card);
                refreshUpdateButton(card);
            });

            $(document).on('hidden.bs.modal', '#providerChecklistProofModal', function () {
                if (pendingProofRow && pendingProofRow.length && pendingProofRow.attr('data-is-done') !== '1') {
                    pendingProofRow.find('.provider-checklist-toggle').prop('checked', false);
                }
                pendingProofRow = null;
            });

            $(document).on('click', '#provider-checklist-update-btn', function () {
                const updateBtn = $(this);
                const card = updateBtn.closest('#provider-checklist-card');
                if (!card.length || updateBtn.prop('disabled')) return;
                const items = [];
                checklistRows(card).each(function () {
                    const row = $(this);
                    const itemId = parseInt(row.attr('data-item-id'), 10);
                    const isDone = row.attr('data-is-done') === '1';
                    if (!isNaN(itemId)) {
                        items.push({
                            provider_checklist_item_id: itemId,
                            is_done: isDone,
                            provider_id: isDone ? (row.attr('data-provider-id') || null) : null
                        });
                    }
                });
                updateBtn.prop('disabled', true);
                $.ajax({
                    url: bulkUrl,
                    type: 'PUT',
                    contentType: 'application/json',
                    data: JSON.stringify({ items: items, _token: token }),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    success: function () {
                        exitEditMode(card);
                        card.find('tbody tr').each(function () {
                            const row = $(this);
                            row.attr('data-initial-done', row.attr('data-is-done'));
                            row.attr('data-initial-provider-id', row.attr('data-provider-id') || '');
                        });
                        toastr && toastr.success('{{ translate("Checklist_updated_successfully") }}');
                        var currentUrl = window.location.href;
                        $.get(currentUrl).done(function (html) {
                            var $parsed = $(html);
                            var $newChecklist = $parsed.find('#provider-checklist-card');
                            if ($newChecklist.length && card.length) {
                                card.replaceWith($newChecklist);
                            }
                            var $newChangeHistory = $parsed.find('#lead-change-history-card');
                            var $currentChangeHistory = $('#lead-change-history-card');
                            if ($newChangeHistory.length && $currentChangeHistory.length) {
                                $currentChangeHistory.replaceWith($newChangeHistory);
                            }
                        });
                    },
                    error: function (xhr) {
                        updateBtn.prop('disabled', false);
                        var message = '{{ translate("Failed_to_update") }}';
                        if (xhr.responseJSON) {
                            if (xhr.responseJSON.message) {
                                message = xhr.responseJSON.message;
                            }
                            if (xhr.responseJSON.errors) {
                                var firstKey = Object.keys(xhr.responseJSON.errors)[0];
                                if (firstKey && xhr.responseJSON.errors[firstKey][0]) {
                                    message = xhr.responseJSON.errors[firstKey][0];
                                }
                            }
                        }
                        toastr && toastr.error(message);
                    }
                });
            });
        })();

        @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER && $errors->hasAny(['customer_name', 'phone_number', 'contacted_through', 'status_id', 'handled_by', 'contacted_at', 'remarks', 'related_lead_id', 'booking_id', 'recording']))
            $(function () {
                const modalEl = document.getElementById('addOutboundEnquiryModal');
                if (modalEl && window.bootstrap?.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            });
        @endif

        @if($errors->has('revert_reason'))
            $(function () {
                const modalEl = document.getElementById('leadRevertUnknownModal');
                if (modalEl && window.bootstrap?.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            });
        @endif
    </script>
    <script>
        (function () {
            'use strict';

            if (window.__leadActivityFiltersBound) {
                return;
            }

            function getEls(root) {
                return {
                    timeline: root.querySelector('#lead-activity-timeline'),
                    table: root.querySelector('#lead-activity-table'),
                    comments: root.querySelector('#lead-activity-comments'),
                    proof: root.querySelector('#lead-activity-proof'),
                    followupSection: root.querySelector('.activity-table-section--followups'),
                    changeSection: root.querySelector('.activity-table-section--changes'),
                    callSection: root.querySelector('.activity-table-section--calls'),
                };
            }

            function filterTableSections(els, filter) {
                if (els.followupSection) {
                    els.followupSection.style.display = (filter === 'followup') ? '' : 'none';
                }
                if (els.changeSection) {
                    els.changeSection.style.display = (filter === 'change') ? '' : 'none';
                }
                if (els.callSection) {
                    els.callSection.style.display = (filter === 'call') ? '' : 'none';
                }
            }

            function setActivePill(root, filter) {
                root.querySelectorAll('[data-activity-filter]').forEach(function (pill) {
                    pill.classList.toggle('is-active', pill.getAttribute('data-activity-filter') === filter);
                });
            }

            function getInitialActivityFilter(root) {
                var params = new URLSearchParams(window.location.search);
                var fromQuery = params.get('activity');
                if (fromQuery === 'comment' || fromQuery === 'followup' || fromQuery === 'change' || fromQuery === 'call' || fromQuery === 'proof') {
                    return fromQuery;
                }
                if (window.location.hash === '#lead-comments') {
                    return 'comment';
                }
                if (window.location.hash === '#lead-proof' || window.location.hash === '#lead-activity-proof') {
                    return 'proof';
                }
                var active = root.querySelector('[data-activity-filter].is-active');
                return active ? active.getAttribute('data-activity-filter') : 'comment';
            }

            function applyActivityFilter(root, filter) {
                filter = filter || 'comment';
                var els = getEls(root);
                setActivePill(root, filter);

                if (els.proof) {
                    els.proof.classList.toggle('is-visible', filter === 'proof');
                }

                if (filter === 'comment') {
                    if (els.timeline) {
                        els.timeline.classList.add('is-hidden');
                    }
                    if (els.table) {
                        els.table.classList.remove('is-visible');
                    }
                    if (els.comments) {
                        els.comments.classList.add('is-visible');
                    }
                    return;
                }

                if (els.comments) {
                    els.comments.classList.remove('is-visible');
                }
                if (els.timeline) {
                    els.timeline.classList.add('is-hidden');
                }
                if (filter === 'proof') {
                    if (els.table) {
                        els.table.classList.remove('is-visible');
                    }
                    return;
                }
                if (els.table) {
                    els.table.classList.add('is-visible');
                }
                filterTableSections(els, filter);
            }

            function syncLeadActivityPanel(root) {
                if (!root) {
                    return;
                }
                applyActivityFilter(root, getInitialActivityFilter(root));

                var activityPanel = root.querySelector('#lead-activity');
                if (!activityPanel) {
                    return;
                }

                var params = new URLSearchParams(window.location.search);
                var hash = window.location.hash;
                if (
                    params.get('activity') === 'comment' ||
                    params.get('activity') === 'proof' ||
                    hash === '#lead-activity' ||
                    hash === '#lead-comments' ||
                    hash === '#lead-proof' ||
                    hash === '#lead-activity-proof'
                ) {
                    activityPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }

            document.addEventListener('click', function (event) {
                var root = event.target.closest('.lead-detail-v2');
                if (!root) {
                    return;
                }

                var pill = event.target.closest('[data-activity-filter]');
                if (pill && root.contains(pill)) {
                    event.preventDefault();
                    applyActivityFilter(root, pill.getAttribute('data-activity-filter'));
                }
            });

            function bootLeadActivityPanels() {
                document.querySelectorAll('.lead-detail-v2').forEach(syncLeadActivityPanel);
            }

            document.addEventListener('DOMContentLoaded', bootLeadActivityPanels);
            document.addEventListener('admin:page-loaded', function (event) {
                var frame = event.detail && event.detail.root;
                if (!frame) {
                    bootLeadActivityPanels();
                    return;
                }
                if (frame.classList && frame.classList.contains('lead-detail-v2')) {
                    syncLeadActivityPanel(frame);
                }
                frame.querySelectorAll('.lead-detail-v2').forEach(syncLeadActivityPanel);
            });

            if (document.readyState !== 'loading') {
                bootLeadActivityPanels();
            }

            window.__leadActivityFiltersBound = true;
        })();
    </script>
    <script>
        (function () {
            if (window.__leadProofFormBound) {
                return;
            }
            document.addEventListener('submit', function (event) {
                var form = event.target.closest('#lead-proof-form');
                if (!form) {
                    return;
                }
                event.preventDefault();
                var btn = form.querySelector('button[type=submit]');
                var notice = document.getElementById('lead-proof-notice');
                if (!form.checkValidity()) {
                    form.reportValidity();
                    return;
                }
                if (btn) btn.disabled = true;
                fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': @json(csrf_token()),
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
                }).then(function (res) {
                    if (!res.ok || !res.j.success) {
                        if (btn) btn.disabled = false;
                        var errs = res.j.errors ? Object.values(res.j.errors).flat() : [];
                        var msg = errs[0] || res.j.message || 'Could not save other contact.';
                        if (notice) {
                            notice.textContent = msg;
                            notice.classList.remove('d-none', 'text-success');
                            notice.classList.add('text-danger');
                        }
                        if (window.toastr) window.toastr.error(msg);
                        return;
                    }
                    var url = new URL(window.location.href);
                    url.searchParams.set('activity', 'proof');
                    url.hash = 'lead-activity';
                    window.location.href = url.toString();
                }).catch(function () {
                    if (btn) btn.disabled = false;
                    if (notice) {
                        notice.textContent = 'Network error. Try again.';
                        notice.classList.remove('d-none', 'text-success');
                        notice.classList.add('text-danger');
                    }
                });
            });
            window.__leadProofFormBound = true;
        })();
    </script>
    <script>
        window.staffChatEntitySearchUrl = @json(route('admin.chat.entity-search'));
    </script>
    <script src="{{ asset('assets/chatting-module/js/staff-chat-compose.js') }}?v={{ @filemtime(public_path('assets/chatting-module/js/staff-chat-compose.js')) ?: time() }}-commentfix2"></script>
    <script>
        window.commentAttachmentsEmptyMessage = @json(translate('Please_write_a_comment_or_attach_a_file'));
        window.commentAttachmentsLoadingMessage = @json(translate('Adding_comment'));
        window.commentAttachmentsSuccessMessage = @json(translate('Comment_added_successfully'));
    </script>
    <script src="{{ asset('assets/common/js/comment-attachments.js') }}?v={{ @filemtime(public_path('assets/common/js/comment-attachments.js')) ?: time() }}-commentfix2"></script>
    <script>
        (function () {
            function csrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            }

            document.querySelectorAll('.lead-comment-pin-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var url = btn.getAttribute('data-url');
                    if (!url) return;
                    btn.disabled = true;
                    fetch(url, {
                        method: 'PUT',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken(),
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    })
                        .then(function (r) { return r.json(); })
                        .then(function () { window.location.reload(); })
                        .catch(function () {
                            btn.disabled = false;
                            if (typeof toastr !== 'undefined') toastr.error(@json(translate('Failed_to_update')));
                        });
                });
            });

            var pendingCommentDeleteUrl = '';
            var commentDeleteModalEl = document.getElementById('deleteLeadCommentModal');
            var commentDeleteLabelEl = document.getElementById('deleteLeadCommentModalItem');
            var commentDeleteConfirmBtn = document.getElementById('deleteLeadCommentConfirmBtn');

            document.querySelectorAll('.lead-comment-delete-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var url = btn.getAttribute('data-url');
                    if (!url || !commentDeleteModalEl || typeof bootstrap === 'undefined') return;
                    pendingCommentDeleteUrl = url;
                    if (commentDeleteLabelEl) {
                        commentDeleteLabelEl.textContent = btn.getAttribute('data-label') || '';
                    }
                    if (commentDeleteConfirmBtn) {
                        commentDeleteConfirmBtn.disabled = false;
                    }
                    bootstrap.Modal.getOrCreateInstance(commentDeleteModalEl).show();
                });
            });

            if (commentDeleteConfirmBtn) {
                commentDeleteConfirmBtn.addEventListener('click', function () {
                    if (!pendingCommentDeleteUrl) return;
                    commentDeleteConfirmBtn.disabled = true;
                    fetch(pendingCommentDeleteUrl, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken(),
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    })
                        .then(function (r) {
                            if (!r.ok) throw new Error('delete failed');
                            return r.json();
                        })
                        .then(function () { window.location.reload(); })
                        .catch(function () {
                            commentDeleteConfirmBtn.disabled = false;
                            if (commentDeleteModalEl && typeof bootstrap !== 'undefined') {
                                bootstrap.Modal.getOrCreateInstance(commentDeleteModalEl).hide();
                            }
                            if (typeof toastr !== 'undefined') toastr.error(@json(translate('Failed_to_update')));
                        });
                });
            }

            var commentsWrap = document.getElementById('leadCommentsListWrap');
            if (commentsWrap) {
                commentsWrap.scrollTop = commentsWrap.scrollHeight;
            }

        })();
    </script>
    @include('leadmanagement::admin.leads.partials._lead-edit-followup-scripts')
    @include('leadmanagement::admin.leads.partials._lead-temperature-script')
    <script>
    (function ($) {
        function bindDeleteLeadProofModal() {
            var $modal = $('#deleteLeadModal');
            if (!$modal.length || $modal.data('proof-bound')) {
                return;
            }
            $modal.data('proof-bound', true);

            var providerUrl = $modal.data('provider-search-url');
            var leadUrl = $modal.data('lead-search-url');
            var bookingUrl = $modal.data('booking-search-url');
            var excludeLeadId = $modal.data('exclude-lead-id');
            var $form = $('#deleteLeadForm');
            var $type = $('#deletion_reason_type');
            var $providerWrap = $('#delete-proof-provider-wrap');
            var $leadWrap = $('#delete-proof-lead-wrap');
            var $bookingWrap = $('#delete-proof-booking-wrap');
            var $provider = $('#deletion_linked_provider_id');
            var $lead = $('#deletion_linked_lead_id');
            var $booking = $('#deletion_linked_booking_id');
            var $notes = $('#deletion_reason');
            var $submit = $('#deleteLeadSubmitBtn');

            function destroySelect2($el) {
                if ($el.length && $el.data('select2')) {
                    $el.off('change.deleteProof').select2('destroy');
                }
            }

            function refreshSubmit() {
                var type = $type.val();
                var notes = ($notes.val() || '').trim();
                var ok = !!type && notes.length >= 3;

                if (type === 'already_provider') {
                    ok = ok && !!$provider.val();
                } else if (type === 'duplicate_lead') {
                    ok = ok && !!$lead.val();
                } else if (type === 'related_booking') {
                    ok = ok && !!$booking.val();
                } else if (type !== 'other') {
                    ok = false;
                }

                $submit.prop('disabled', !ok);
            }

            function initAjaxSelect2($el, url, extraData) {
                if (!$el.length || !$.fn.select2) {
                    refreshSubmit();
                    return;
                }
                destroySelect2($el);
                $el.select2({
                    width: '100%',
                    allowClear: true,
                    placeholder: $el.data('placeholder') || '',
                    dropdownParent: $modal,
                    ajax: {
                        url: url,
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return Object.assign({
                                q: params.term || '',
                                selected: $el.val() || ''
                            }, extraData || {});
                        },
                        processResults: function (data) {
                            return data;
                        },
                        cache: true
                    },
                    minimumInputLength: 0
                });

                $el.off('change.deleteProof').on('change.deleteProof', refreshSubmit);

                var selected = $el.val();
                if (selected) {
                    $.get(url, Object.assign({ selected: selected }, extraData || {}), function (data) {
                        var match = (data.results || []).find(function (item) {
                            return String(item.id) === String(selected);
                        });
                        if (match) {
                            var option = new Option(match.text, match.id, true, true);
                            $el.append(option).trigger('change');
                        }
                        refreshSubmit();
                    });
                } else {
                    refreshSubmit();
                }
            }

            function clearProofSelects() {
                destroySelect2($provider);
                $provider.empty().val(null);
                destroySelect2($lead);
                $lead.empty().val(null);
                destroySelect2($booking);
                $booking.empty().val(null);
            }

            function refreshDeleteProofUi() {
                var type = $type.val();
                var isProvider = type === 'already_provider';
                var isLead = type === 'duplicate_lead';
                var isBooking = type === 'related_booking';

                $providerWrap.toggleClass('d-none', !isProvider);
                $leadWrap.toggleClass('d-none', !isLead);
                $bookingWrap.toggleClass('d-none', !isBooking);

                $provider.prop('required', isProvider);
                $lead.prop('required', isLead);
                $booking.prop('required', isBooking);
                $notes.prop('required', true).attr('minlength', 3);

                if (isProvider) {
                    initAjaxSelect2($provider, providerUrl);
                } else if (isLead) {
                    initAjaxSelect2($lead, leadUrl, { exclude_id: excludeLeadId });
                } else if (isBooking) {
                    initAjaxSelect2($booking, bookingUrl);
                } else {
                    clearProofSelects();
                    refreshSubmit();
                }
            }

            $type.on('change', function () {
                clearProofSelects();
                refreshDeleteProofUi();
            });
            $notes.on('input change', refreshSubmit);

            $form.on('submit', function (e) {
                refreshSubmit();
                if ($submit.prop('disabled')) {
                    e.preventDefault();
                }
            });

            $modal.on('shown.bs.modal', function () {
                refreshDeleteProofUi();
            });

            $modal.on('hidden.bs.modal', function () {
                clearProofSelects();
                refreshSubmit();
            });

            refreshDeleteProofUi();
        }

        $(function () {
            bindDeleteLeadProofModal();
        });
    })(jQuery);
    </script>
@endpush

@if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER)
    @include('leadmanagement::admin.outbound-enquiries.partials._form_script')
    @include('leadmanagement::admin.outbound-enquiries.partials._recording_script')
@endif

