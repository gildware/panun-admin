@extends('adminmodule::layouts.new-master')

@section('title', translate('Call_details'))

@section('content')
    <div class="main-content">
        <div class="container-fluid">
            <div class="page-title-wrap d-flex justify-content-between flex-wrap align-items-center gap-3 mb-3">
                <h2 class="page-title mb-0">{{ translate('Call_details') }}</h2>
                <a href="{{ $call->trashed() ? route('admin.calls.index', ['status' => 'deleted']) : route('admin.calls.index') }}" class="btn btn-outline-secondary">
                    {{ $call->trashed() ? translate('Back_to_deleted_calls') : translate('Back') }}
                </a>
            </div>

            @if($call->trashed())
                @php
                    $deletedByUser = $call->deletedByUser;
                    $deletedByName = trim((string) (($deletedByUser->first_name ?? '').' '.($deletedByUser->last_name ?? '')));
                    if ($deletedByName === '' && $deletedByUser) {
                        $deletedByName = (string) ($deletedByUser->email ?: $deletedByUser->phone);
                    }
                @endphp
                <div class="alert alert-warning mb-3">
                    <div class="fw-medium mb-1">{{ translate('This_call_is_deleted') }}</div>
                    <div class="small text-muted mt-1">
                        {{ translate('Deleted_by') }}: {{ $deletedByName !== '' ? $deletedByName : '—' }}
                        · {{ translate('Deleted_at') }}: {{ optional($call->deleted_at)->format('d M Y H:i') }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="{{ route('admin.calls.index', ['status' => 'deleted']) }}" class="btn btn-sm btn--secondary">{{ translate('Back_to_deleted_calls') }}</a>
                        @if(is_super_admin())
                            <form method="post" action="{{ route('admin.calls.deleted.restore', $call->id) }}" data-turbo="false">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-success">{{ translate('Restore') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card">
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">{{ translate('Time') }}</dt>
                                <dd class="col-sm-8">{{ $call->formatIst('started_at') }}</dd>

                                <dt class="col-sm-4">{{ translate('Direction') }}</dt>
                                <dd class="col-sm-8">{{ $call->directionLabel() }}</dd>

                                <dt class="col-sm-4">{{ translate('Phone') }}</dt>
                                <dd class="col-sm-8">{{ $call->customer_phone ?: '—' }}</dd>

                                <dt class="col-sm-4">{{ translate('Superfone_number') }}</dt>
                                <dd class="col-sm-8">{{ $call->superfone_number ?: '—' }}</dd>

                                <dt class="col-sm-4">{{ translate('Result') }}</dt>
                                <dd class="col-sm-8">{{ $call->outcomeLabel() }} @if($call->disposition)<span class="text-muted">({{ $call->disposition }})</span>@endif</dd>

                                @if(isset($contactMarks) && $contactMarks->isNotEmpty())
                                    <dt class="col-sm-4">{{ translate('Marked_contacted') }}</dt>
                                    <dd class="col-sm-8">
                                        @foreach($contactMarks as $cm)
                                            @php
                                                $cmActor = $cm->actorName();
                                                $cmWhen = $cm->formattedContactedAt();
                                                $cmBadgeStyle = match ($cm->channel) {
                                                    'not_picked' => 'background:#fff4e5;color:#b45309;',
                                                    'chat' => 'background:#e7f0ff;color:#1d4ed8;',
                                                    default => 'background:#e7f6ee;color:#0f7a3a;',
                                                };
                                            @endphp
                                            <div class="{{ !$loop->first ? 'mt-2 pt-2 border-top' : '' }}">
                                                <span class="badge rounded-pill" style="{{ $cmBadgeStyle }}font-weight:700;">{{ $cm->channelLabel() }}</span>
                                                <span class="text-muted small ms-1">
                                                    @if($cmActor !== '')
                                                        · {{ $cmActor }}
                                                    @endif
                                                    @if($cmWhen !== '')
                                                        · {{ $cmWhen }}
                                                    @endif
                                                    @if((int) $cm->superfone_call_id !== (int) $call->id)
                                                        · <a href="{{ route('admin.calls.show', $cm->superfone_call_id) }}">{{ translate('Via_related_call') }} #{{ $cm->superfone_call_id }}</a>
                                                    @endif
                                                </span>
                                                @if(filled($cm->remarks))
                                                    <div class="small text-muted mt-1" style="white-space: pre-wrap;">{{ trim((string) $cm->remarks) }}</div>
                                                @endif
                                                @if($cm->hasAttachment())
                                                    @php $cmAttachmentUrl = route('admin.calls.contact.attachment', $cm); @endphp
                                                    <div class="mt-2">
                                                        @if($cm->isAudioAttachment())
                                                            <audio controls preload="metadata" class="w-100" style="height: 40px;" src="{{ $cmAttachmentUrl }}"></audio>
                                                        @elseif($cm->isImageAttachment())
                                                            <a href="{{ $cmAttachmentUrl }}" target="_blank" rel="noopener" class="d-inline-block">
                                                                <img src="{{ $cmAttachmentUrl }}" alt="{{ $cm->attachment_original_name ?: translate('Attachment') }}" class="rounded border" style="max-height: 140px; max-width: 100%;">
                                                            </a>
                                                        @else
                                                            <a href="{{ $cmAttachmentUrl }}" target="_blank" rel="noopener" class="small">
                                                                {{ $cm->attachment_original_name ?: translate('View_attachment') }}
                                                            </a>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </dd>
                                @endif

                                <dt class="col-sm-4">{{ translate('Duration') }}</dt>
                                <dd class="col-sm-8">{{ $call->durationLabel() }}</dd>

                                <dt class="col-sm-4">{{ translate('Answered_at') }}</dt>
                                <dd class="col-sm-8">{{ $call->formatIst('answered_at') }}</dd>

                                <dt class="col-sm-4">{{ translate('Ended_at') }}</dt>
                                <dd class="col-sm-8">{{ $call->formatIst('ended_at') }}</dd>

                                <dt class="col-sm-4">{{ translate('Employee') }}</dt>
                                <dd class="col-sm-8">
                                    {{ $call->staff_name ?: '—' }}
                                    @if($call->staff_phone)
                                        <span class="text-muted">· {{ $call->staff_phone }}</span>
                                    @endif
                                </dd>

                                <dt class="col-sm-4">{{ translate('Lead') }}</dt>
                                <dd class="col-sm-8">
                                    @include('leadmanagement::admin.calls._lead_cell', [
                                        'call' => $call,
                                        'openBookings' => $bookingChoices ?? collect(),
                                    ])
                                </dd>

                                <dt class="col-sm-4">{{ translate('Booking') }}</dt>
                                <dd class="col-sm-8">
                                    @if($call->booking)
                                        <a href="{{ route('admin.booking.details', [$call->booking_id, 'web_page' => 'details']) }}">
                                            {{ $call->booking->readable_id ?: $call->booking_id }}
                                        </a>
                                        <span class="text-muted">· {{ ucfirst(str_replace('_', ' ', (string) $call->booking->booking_status)) }}</span>
                                    @else
                                        —
                                    @endif
                                </dd>

                                @php
                                    $wrapupStatus = $call->wrapupStatus();
                                    $isWrapped = $call->isWrappedUp();
                                    $currentUserId = auth()->id() ? (string) auth()->id() : '';
                                    $canWrapCall = ! $call->trashed()
                                        && ! $isWrapped
                                        && (is_super_admin() || $call->employee_user_id === null || (string) $call->employee_user_id === $currentUserId);
                                    $canRevertNotRelevant = ! $call->trashed() && $wrapupStatus === 'not_relevant';
                                    $wrappedByUser = $call->wrapupCompletedByUser;
                                    $wrappedByName = trim((string) (($wrappedByUser->first_name ?? '').' '.($wrappedByUser->last_name ?? '')));
                                    if ($wrappedByName === '' && $wrappedByUser) {
                                        $wrappedByName = (string) ($wrappedByUser->email ?: $wrappedByUser->phone);
                                    }
                                    $wrapupText = $wrapupStatus === 'not_relevant'
                                        ? trim((string) ($call->wrapup_skip_reason ?: ''))
                                        : trim((string) ($call->wrapup_remarks ?: ''));
                                @endphp
                                <dt class="col-sm-4">{{ translate('Wrap_up') }}</dt>
                                <dd class="col-sm-8">
                                    @if($wrapupStatus === 'wrapped')
                                        <span class="badge rounded-pill" style="background:#e7f6ee;color:#0f7a3a;font-weight:700;">{{ translate('Wrapped') }}</span>
                                    @elseif($wrapupStatus === 'not_relevant')
                                        <span class="badge rounded-pill" style="background:#f1f3f5;color:#4b5563;font-weight:700;">{{ translate('Not_relevant') }}</span>
                                    @else
                                        <span class="badge rounded-pill" style="background:#fff4e5;color:#b45309;font-weight:700;">{{ translate('Pending') }}</span>
                                    @endif
                                    @if($isWrapped)
                                        <span class="text-muted small ms-1">
                                            @if($wrappedByName !== '')
                                                · {{ $wrappedByName }}
                                            @endif
                                            @if($call->wrapup_completed_at)
                                                · {{ $call->wrapup_completed_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
                                            @endif
                                        </span>
                                    @endif
                                    @if($wrapupText !== '')
                                        <div class="small text-muted mt-1" style="white-space: pre-wrap;">{{ $wrapupText }}</div>
                                    @endif
                                    @if($call->wrapup_reverted_at)
                                        @php
                                            $revertedByUser = $call->wrapupRevertedByUser;
                                            $revertedByName = trim((string) (($revertedByUser->first_name ?? '').' '.($revertedByUser->last_name ?? '')));
                                            if ($revertedByName === '' && $revertedByUser) {
                                                $revertedByName = (string) ($revertedByUser->email ?: $revertedByUser->phone);
                                            }
                                        @endphp
                                        <div class="small text-muted mt-2">
                                            <span class="fw-medium">{{ translate('Reverted_from_not_relevant') }}</span>
                                            @if($revertedByName !== '')
                                                · {{ $revertedByName }}
                                            @endif
                                            · {{ $call->wrapup_reverted_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
                                            @if(filled($call->wrapup_revert_reason))
                                                <div class="mt-1" style="white-space: pre-wrap;">{{ translate('Revert_reason') }}: {{ $call->wrapup_revert_reason }}</div>
                                            @endif
                                        </div>
                                    @endif
                                    @if(!empty($call->wrapup_whatsapp_status) && $call->wrapup_whatsapp_status !== 'not_applicable')
                                        @php
                                            $waBadgeStyle = match ($call->wrapup_whatsapp_status) {
                                                'sent', 'already_sent' => 'background:#e7f6ee;color:#0f7a3a;',
                                                'failed' => 'background:#fee2e2;color:#b91c1c;',
                                                default => 'background:#fff4e5;color:#b45309;',
                                            };
                                            $waBadgeLabel = match ($call->wrapup_whatsapp_status) {
                                                'sent' => 'WhatsApp sent',
                                                'already_sent' => 'WhatsApp already sent',
                                                'failed' => 'WhatsApp failed',
                                                'skipped' => 'WhatsApp skipped',
                                                default => ucfirst((string) $call->wrapup_whatsapp_status),
                                            };
                                        @endphp
                                        <div class="mt-2">
                                            <span class="badge rounded-pill" style="{{ $waBadgeStyle }}font-weight:700;">{{ $waBadgeLabel }}</span>
                                            @if($call->wrapup_whatsapp_sent_at)
                                                <span class="text-muted small ms-1">· {{ $call->wrapup_whatsapp_sent_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                                            @endif
                                            @if(!empty($call->wrapup_whatsapp_body))
                                                <div class="small text-muted mt-1" style="white-space: pre-wrap;">{{ $call->wrapup_whatsapp_body }}</div>
                                            @elseif(!empty($call->wrapup_whatsapp_skip_reason))
                                                <div class="small text-muted mt-1">{{ $call->wrapup_whatsapp_skip_reason }}</div>
                                            @endif
                                            @if(!empty($call->wrapup_whatsapp_error))
                                                <div class="small text-danger mt-1">{{ $call->wrapup_whatsapp_error }}</div>
                                            @endif
                                        </div>
                                    @endif
                                </dd>

                                    <dt class="col-sm-4">{{ translate('Actions') }}</dt>
                                    <dd class="col-sm-8 d-flex flex-wrap gap-2">
                                        @if($call->trashed())
                                            <span class="text-muted">{{ translate('Restore_to_edit_this_call') }}</span>
                                        @else
                                            @if($canWrapCall)
                                                <button type="button"
                                                        class="btn btn--primary calls-link-lead-btn"
                                                        data-call-wrapup-modal="{{ route('admin.calls.wrap-up.modal', $call) }}"
                                                        data-call-wrapup-id="{{ $call->id }}">
                                                    {{ translate('Wrap_call') }}
                                                </button>
                                            @endif
                                            @if($canRevertNotRelevant)
                                                <button type="button"
                                                        class="btn btn-outline-secondary calls-revert-wrapup-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#call-revert-wrapup-modal">
                                                    {{ translate('Revert_not_relevant') }}
                                                </button>
                                            @endif
                                            @if($call->lead || $call->booking)
                                                <form method="post" action="{{ route('admin.calls.unmatch', $call) }}" class="d-inline" onsubmit="return confirm(@json(translate('Unmatch_this_call')));">
                                                    @csrf
                                                    <button type="submit" class="btn btn--danger calls-unmatch-btn">{{ translate('Unmatch') }}</button>
                                                </form>
                                            @endif
                                            @can('lead_add')
                                                @if(strlen((string) ($call->customer_phone_digits ?: '')) >= 8)
                                                    <button type="button"
                                                            class="btn btn-outline-secondary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#call-create-lead-modal">
                                                        {{ translate('New_lead') }}
                                                    </button>
                                                @endif
                                            @endcan
                                            @if(is_super_admin())
                                                <button type="button"
                                                        class="btn btn-outline-danger calls-delete-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#call-delete-modal"
                                                        title="{{ translate('Delete') }}"
                                                        aria-label="{{ translate('Delete') }}">
                                                    <span class="material-icons" aria-hidden="true" style="font-size:18px;line-height:1;">delete</span>
                                                </button>
                                            @endif
                                        @endif
                                    </dd>

                                <dt class="col-sm-4">{{ translate('Call_id') }}</dt>
                                <dd class="col-sm-8"><code>{{ $call->cdr_uuid }}</code></dd>
                            </dl>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="card mb-3">
                        <div class="card-body">
                            <h3 class="h5">{{ translate('Recording') }}</h3>
                            @if($call->hasRecording())
                                <audio controls preload="metadata" class="w-100" style="height: 54px;" src="{{ route('admin.calls.recording', $call) }}">
                                    <source src="{{ route('admin.calls.recording', $call) }}" type="{{ $call->recording_mime ?: 'audio/mpeg' }}">
                                </audio>
                            @elseif($call->recording_url)
                                <p class="text-muted">{{ $call->recording_error ?: translate('Recording_is_not_saved_yet') }}</p>
                                <form method="post" action="{{ route('admin.calls.recording.download', $call) }}">
                                    @csrf
                                    <button type="submit" class="btn btn--primary">{{ translate('Download_recording') }}</button>
                                </form>
                            @else
                                <p class="text-muted mb-0">{{ translate('No_recording') }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-body">
                            <h3 class="h5">{{ translate('AI_summary') }}</h3>
                            @if($call->summary_text)
                                <p class="mb-0" style="white-space: pre-wrap;">{{ $call->summary_text }}</p>
                            @else
                                <p class="text-muted mb-0">{{ translate('No_summary_yet') }}</p>
                            @endif
                            @if(is_array($call->summary_insights) && $call->summary_insights !== [])
                                <ul class="mt-3 mb-0">
                                    @foreach($call->summary_insights as $insight)
                                        <li>{{ is_scalar($insight) ? $insight : json_encode($insight) }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-3" id="call-change-history-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="h5 mb-0">
                            {{ translate('Change_History') }}
                            <span class="badge rounded-pill bg-light text-dark border ms-1">{{ isset($callHistory) ? $callHistory->count() : 0 }}</span>
                        </h3>
                    </div>
                    @if(isset($callHistory) && $callHistory->isNotEmpty())
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 170px;">{{ translate('Time') }}</th>
                                        <th style="width: 160px;">{{ translate('By') }}</th>
                                        <th style="width: 160px;">{{ translate('Action') }}</th>
                                        <th>{{ translate('Details') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($callHistory as $entry)
                                        @php
                                            $d = is_array($entry['details'] ?? null) ? $entry['details'] : [];
                                            $entryContact = $entry['contact'] ?? null;
                                        @endphp
                                        <tr>
                                            <td class="text-nowrap small text-muted">{{ $entry['when'] }}</td>
                                            <td class="small fw-medium">{{ $entry['actor'] }}</td>
                                            <td class="text-nowrap">
                                                <span class="badge rounded-pill" style="{{ $entry['badge_style'] }}font-weight:700;">{{ $entry['action_label'] }}</span>
                                            </td>
                                            <td class="small">
                                                <div class="fw-medium">{{ $entry['summary'] }}</div>
                                                @if(!empty($d['from']) && !empty($d['to']) && $d['from'] !== $d['to'])
                                                    <div class="text-muted mt-1">{{ $d['from'] }} → {{ $d['to'] }}</div>
                                                @elseif(!empty($d['from']) && empty($d['to']))
                                                    <div class="text-muted mt-1">{{ translate('Previous') }}: {{ $d['from'] }}</div>
                                                @endif
                                                @if(!empty($d['reason']))
                                                    <div class="text-muted mt-1" style="white-space: pre-wrap;">{{ translate('Reason') }}: {{ $d['reason'] }}</div>
                                                @endif
                                                @if(!empty($d['previous_reason']))
                                                    <div class="text-muted mt-1" style="white-space: pre-wrap;">{{ translate('Marked_not_relevant_reason') }}: {{ $d['previous_reason'] }}</div>
                                                @endif
                                                @if(!empty($d['remarks']))
                                                    <div class="text-muted mt-1" style="white-space: pre-wrap;">{{ translate('Remarks') }}: {{ $d['remarks'] }}</div>
                                                @endif
                                                @if(!empty($d['link_reason']))
                                                    <div class="text-muted mt-1">{{ translate('Link_reason') }}: {{ ucfirst(str_replace('_', ' ', (string) $d['link_reason'])) }}</div>
                                                @endif
                                                @if(!empty($d['whatsapp_status']))
                                                    <div class="text-muted mt-1">WhatsApp: {{ ucfirst(str_replace('_', ' ', (string) $d['whatsapp_status'])) }}</div>
                                                @endif
                                                @if(!empty($d['wrapup_reset']))
                                                    <div class="text-muted mt-1">{{ translate('Wrap_up_reset_to_pending') }}</div>
                                                @endif
                                                @if($entryContact && $entryContact->hasAttachment())
                                                    @php $histAttUrl = route('admin.calls.contact.attachment', $entryContact); @endphp
                                                    <div class="mt-1">
                                                        <a href="{{ $histAttUrl }}" target="_blank" rel="noopener">
                                                            {{ $entryContact->attachment_original_name ?: translate('View_attachment') }}
                                                        </a>
                                                    </div>
                                                @elseif(!empty($d['attachment']))
                                                    <div class="text-muted mt-1">{{ translate('Attachment') }}: {{ $d['attachment'] }}</div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-muted small mb-0">{{ translate('No_call_history_yet') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @can('lead_add')
        @if(strlen((string) ($call->customer_phone_digits ?: '')) >= 8)
            <div class="modal fade" id="call-create-lead-modal" tabindex="-1" aria-labelledby="call-create-lead-modal-title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="post" id="call-create-lead-form" action="{{ route('admin.calls.create-lead', $call) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="call-create-lead-modal-title">{{ translate('New_lead') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                            </div>
                            <div class="modal-body">
                                <p class="mb-2">{{ translate('Create_new_lead_from_this_call_confirm') }}</p>
                                <p id="call-create-lead-phone" class="fw-bold mb-0">{{ $call->customer_phone }}</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                <button type="submit" class="btn btn--primary">{{ translate('Confirm') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan

    @if($canRevertNotRelevant)
        <div class="modal fade" id="call-revert-wrapup-modal" tabindex="-1" aria-labelledby="call-revert-wrapup-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="post" id="call-revert-wrapup-form" action="{{ route('admin.calls.wrap-up.revert', $call) }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="call-revert-wrapup-modal-title">{{ translate('Revert_not_relevant') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted mb-2">
                                {{ $call->customer_phone ?: ($call->cdr_uuid ?: ('#'.$call->id)) }} · {{ $call->formatIst('started_at') }}
                            </p>
                            @if(filled($call->wrapup_skip_reason))
                                <div class="alert alert-light border py-2 px-3 small mb-3">
                                    <span class="text-muted">{{ translate('Marked_not_relevant_reason') }}:</span>
                                    <span class="fw-medium">{{ trim((string) $call->wrapup_skip_reason) }}</span>
                                </div>
                            @endif
                            <div class="mb-0">
                                <label class="form-label" for="call-revert-reason">{{ translate('Revert_reason') }} <span class="text-danger">*</span></label>
                                <textarea name="revert_reason"
                                          id="call-revert-reason"
                                          class="form-control @error('revert_reason') is-invalid @enderror"
                                          rows="3"
                                          minlength="5"
                                          maxlength="500"
                                          required
                                          placeholder="{{ translate('Enter_call_revert_reason') }}">{{ old('revert_reason') }}</textarea>
                                @error('revert_reason')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                            <button type="submit" class="btn btn-warning">{{ translate('Revert_to_pending') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if(is_super_admin())
        <div class="modal fade" id="call-delete-modal" tabindex="-1" aria-labelledby="call-delete-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-body pt-5 p-md-5">
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                        <div class="d-flex justify-content-center mb-4">
                            <img width="75" height="75"
                                 src="{{ asset('assets/admin-module/img/media/delete.png') }}"
                                 class="rounded-circle" alt="">
                        </div>
                        <h3 class="text-center mb-2 fw-medium" id="call-delete-modal-title">
                            {{ translate('Are_you_sure_you_want_to_delete_this_call') }}
                        </h3>
                        <p class="text-center fs-12 fw-medium text-muted mb-1">
                            {{ $call->customer_phone ?: ($call->cdr_uuid ?: ('#'.$call->id)) }} · {{ $call->formatIst('started_at') }}
                        </p>
                        <p class="text-center fs-12 text-muted mb-0">{{ translate('Call_will_move_to_deleted_calls') }}</p>
                        <form method="post" action="{{ route('admin.calls.destroy', $call) }}">
                            @csrf
                            @method('DELETE')
                            <div class="d-flex justify-content-center gap-3 mt-3">
                                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">
                                    {{ translate('Cancel') }}
                                </button>
                                <button type="submit" class="btn btn-danger">
                                    {{ translate('Delete') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('script')
    <script>
        window.addEventListener('call-wrapup:updated', function () {
            window.location.reload();
        });

        (function () {
            var modalEl = document.getElementById('call-revert-wrapup-modal');
            var reasonInput = document.getElementById('call-revert-reason');
            if (!modalEl) return;

            modalEl.addEventListener('shown.bs.modal', function () {
                if (reasonInput) {
                    reasonInput.focus();
                }
            });

            @if($errors->has('revert_reason'))
            if (window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            @endif
        })();
    </script>
@endpush
