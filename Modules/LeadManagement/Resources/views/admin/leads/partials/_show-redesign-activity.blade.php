<section class="activity-panel" id="lead-activity">
    @php
        $activityTab = request('activity');
        if (! in_array($activityTab, ['comment', 'followup', 'change', 'call', 'proof'], true)) {
            $activityTab = 'comment';
        }
        $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
        $proofs = ! empty($leadProgress['proofs'])
            ? $leadProgress['proofs']
            : \Modules\LeadManagement\Entities\LeadContactProof::query()->where('lead_id', $lead->id)->orderByDesc('id')->get();
        $proofCount = $proofs->count();
        $leadAllowsPendingFollowup = $leadAllowsPendingFollowup ?? !empty($leadOpenStatus);
        $progressClosed = ! empty($leadProgress['progress']) && $leadProgress['progress']->step === $C::CLOSED;
        $canEditProof = ! $lead->trashed() && ! $progressClosed && auth()->user()?->can('lead_update');
        $howSources = collect($C::PROOF_CHANNELS)->except(['sim_call']);
    @endphp
    <div class="activity-toolbar">
        <div class="filter-pills" role="tablist" aria-label="{{ translate('Activity') }}">
            <button type="button" class="filter-pill {{ $activityTab === 'comment' ? 'is-active' : '' }}" data-activity-filter="comment">
                {{ translate('Comments') }} <span class="count">{{ $activityCommentCount }}</span>
            </button>
            <button type="button" class="filter-pill {{ $activityTab === 'followup' ? 'is-active' : '' }}" data-activity-filter="followup">
                {{ translate('Follow_ups') }} <span class="count">{{ $lead->followups->count() + (!empty($hasScheduledFollowup) ? 1 : 0) }}</span>
            </button>
            <button type="button" class="filter-pill {{ $activityTab === 'change' ? 'is-active' : '' }}" data-activity-filter="change">
                {{ translate('Change_History') }} <span class="count">{{ $activityChangeCount }}</span>
            </button>
            <button type="button" class="filter-pill {{ $activityTab === 'call' ? 'is-active' : '' }}" data-activity-filter="call">
                {{ translate('Call_Logs') }} <span class="count">{{ $activityCallCount }}</span>
            </button>
            <button type="button" class="filter-pill {{ $activityTab === 'proof' ? 'is-active' : '' }}" data-activity-filter="proof">
                Other contact <span class="count">{{ $proofCount }}</span>
            </button>
        </div>
    </div>

    {{-- Timeline view (legacy, kept for recording toggles) --}}
    <div class="timeline-view is-hidden" id="lead-activity-timeline">
        <div class="timeline">
            @if(!empty($hasScheduledFollowup))
                <div class="timeline-item" data-activity-type="followup">
                    <div class="timeline-icon timeline-icon--pending"><span class="material-icons">pending_actions</span></div>
                    <div class="timeline-content">
                        <div class="timeline-head">
                            <span class="timeline-title">{{ !empty($pendingFollowupIsOverdue) ? translate('Missed_Follow_up') : (!empty($followupNeedsAttention) ? translate('Follow_up_due') : translate('Scheduled')) }}</span>
                            <span class="timeline-time">{{ translate('due') }} {{ $lead->next_followup_at?->format('d M Y, h:i A') }}</span>
                        </div>
                        <div class="timeline-body">
                            {{ translate('Please_take_action') }}
                            @if(!empty($lead->next_followup_reason))
                                <div class="mt-1">{{ translate('What_needs_to_be_done') }}: {{ $lead->next_followup_reason }}</div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            @foreach($sortedComments->reverse() as $comment)
                @php
                    $commentAuthor = $comment->createdBy;
                    $commentAuthorName = $commentAuthor ? (trim(($commentAuthor->first_name ?? '') . ' ' . ($commentAuthor->last_name ?? '')) ?: $commentAuthor->email) : '—';
                @endphp
                <div class="timeline-item" data-activity-type="comment">
                    <div class="timeline-icon timeline-icon--comment"><span class="material-icons">comment</span></div>
                    <div class="timeline-content">
                        <div class="timeline-head">
                            <span class="timeline-title">{{ $commentAuthorName }}</span>
                            <span class="timeline-time">{{ $comment->created_at?->format('d M Y, h:i A') }}</span>
                        </div>
                        <div class="timeline-body">{!! $commentParser->format($comment->body ?? '') !!}</div>
                    </div>
                </div>
            @endforeach

            @foreach($lead->followups as $followup)
                @php
                    $delayMeta = $followupDelayMeta[$followup->id] ?? null;
                    $dueAt = $delayMeta['due_at'] ?? null;
                    $fuUser = $followup->createdBy;
                    $fuName = $fuUser ? (trim(($fuUser->first_name ?? '') . ' ' . ($fuUser->last_name ?? '')) ?: $fuUser->email) : '—';
                @endphp
                <div class="timeline-item" data-activity-type="followup">
                    <div class="timeline-icon timeline-icon--followup"><span class="material-icons">{{ $followup->isRescheduled() ? 'update' : 'phone_callback' }}</span></div>
                    <div class="timeline-content">
                        <div class="timeline-head">
                            <span class="timeline-title">{{ $followup->followupStatusLabel() }}</span>
                            <span class="timeline-time">{{ $followup->followup_at?->format('d M Y, h:i A') ?? $followup->created_at?->format('d M Y, h:i A') }}</span>
                        </div>
                        <div class="timeline-body">
                            {{ translate('Taken_By') }}: {{ $fuName }}
                            @if($followup->next_followup_at)
                                · {{ translate('Next_Follow_up_Date') }}: {{ $followup->next_followup_at->format('d M Y, h:i A') }}
                            @endif
                            @if(!empty($followup->next_followup_reason))
                                <div class="mt-1">{{ translate('What_needs_to_be_done') }}: {{ $followup->next_followup_reason }}</div>
                            @endif
                        </div>
                        <div class="timeline-meta">
                            @if($followup->isRescheduled() && ($delayMeta['on_time'] ?? null) === false)
                                <span class="chip chip--danger" title="{{ translate('Delayed_by') }} {{ $delayMeta['delay_label'] }}">{{ translate('Missed_Follow_up') }}</span>
                            @endif
                            @if($delayMeta && $dueAt && ! $followup->isRescheduled())
                                @if(! empty($delayMeta['early_label']))
                                    <span class="chip chip--info">{{ translate('Taken_before') }} {{ $delayMeta['early_label'] }}</span>
                                @elseif($delayMeta['on_time'])
                                    <span class="chip chip--success">{{ translate('On_time') }}</span>
                                @else
                                    <span class="chip chip--danger">{{ translate('Delayed_by') }} {{ $delayMeta['delay_label'] }}</span>
                                @endif
                            @elseif($followup->isRescheduled())
                                <span class="chip chip--info">{{ translate('Rescheduled') }}</span>
                            @endif
                            @if($followup->contactChannelLabel())
                                <span class="chip chip--primary">{{ $followup->contactChannelLabel() }}</span>
                            @endif
                            @if($followup->hasWhatsappProof() && $followup->recording_url)
                                <a class="chip chip--primary" href="{{ $followup->recording_url }}" target="_blank" rel="noopener noreferrer">{{ translate('WhatsApp_proof') }}</a>
                            @elseif($followup->hasRecording() && $followup->recording_url)
                                <span class="chip chip--primary">{{ translate('Recording') }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach

            @if(isset($changeLogs))
                @foreach($changeLogs as $log)
                    @php
                        $editorName = '—';
                        if ($log->changedByUser) {
                            $cb = $log->changedByUser;
                            $cbName = trim(($cb->first_name ?? '') . ' ' . ($cb->last_name ?? ''));
                            $editorName = $cbName ?: $cb->email;
                        }
                        $loggedAt = $log->created_at?->format('d M Y, h:i A') ?? '—';
                        $changes = $log->changes ?? [];
                    @endphp
                    @forelse($changes as $fieldKey => $change)
                        <div class="timeline-item" data-activity-type="change">
                            <div class="timeline-icon timeline-icon--change"><span class="material-icons">swap_horiz</span></div>
                            <div class="timeline-content">
                                <div class="timeline-head">
                                    <span class="timeline-title">{{ translate($change['label'] ?? $fieldKey) }}</span>
                                    <span class="timeline-time">{{ $loggedAt }}</span>
                                </div>
                                <div class="timeline-body">
                                    {{ $editorName }}: <span class="text-muted">{{ $change['old'] ?? '—' }}</span> → <strong>{{ $change['new'] ?? '—' }}</strong>
                                    @if(!empty($change['reason']))
                                        <div class="small text-muted mt-1">{{ translate('Reason') }}: {{ $change['reason'] }}</div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="timeline-item" data-activity-type="change">
                            <div class="timeline-icon timeline-icon--change"><span class="material-icons">edit</span></div>
                            <div class="timeline-content">
                                <div class="timeline-head">
                                    <span class="timeline-title">{{ translate('Change_History') }}</span>
                                    <span class="timeline-time">{{ $loggedAt }}</span>
                                </div>
                                <div class="timeline-body">{{ $editorName }}</div>
                            </div>
                        </div>
                    @endforelse
                @endforeach
            @endif

            @if(empty($hasPendingFollowup) && $lead->followups->isEmpty() && $sortedComments->isEmpty() && (empty($changeLogs) || $changeLogs->isEmpty()))
                <p class="text-muted small px-3 py-2 mb-0">{{ translate('No_follow_ups_yet') }}</p>
            @endif
        </div>
    </div>

    {{-- Table view --}}
    <div class="table-view {{ in_array($activityTab, ['followup', 'change', 'call'], true) ? 'is-visible' : '' }}" id="lead-activity-table">
        <div class="activity-table-section activity-table-section--followups" @if(in_array($activityTab, ['change', 'call'], true)) style="display:none;" @endif>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 pt-3 pb-0">
            <p class="table-section-label mb-0">{{ translate('Follow_up_History') }}</p>
            @if(!empty($leadAllowsPendingFollowup) && empty($hasPendingFollowup) && empty($hasScheduledFollowup))
                <button type="button"
                        class="ld-btn ld-btn-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#addFollowupModal"
                        data-followup-mode="add">
                    <span class="material-icons" aria-hidden="true">event</span>
                    {{ translate('Add_Follow_up') }}
                </button>
            @elseif(!empty($hasScheduledFollowup))
                <button type="button"
                        class="ld-btn ld-btn-warning"
                        data-bs-toggle="modal"
                        data-bs-target="#addFollowupModal"
                        data-followup-mode="take">
                    <span class="material-icons" aria-hidden="true">event_available</span>
                    {{ translate('Take_Follow_up') }}
                </button>
            @endif
        </div>
        @if($lead->followups->isEmpty() && empty($hasScheduledFollowup))
            <p class="text-muted small px-3 py-2 mb-0">{{ translate('No_follow_ups_yet') }}</p>
        @else
            <div class="table-responsive lead-followup-history-wrap">
                <table class="data-table lead-followup-history-table lead-followup-history-table--compact mb-0">
                    <thead>
                        <tr>
                            <th>{{ translate('Scheduled') }}</th>
                            <th>{{ translate('Taken_on') }}</th>
                            <th>{{ translate('Delay') }}</th>
                            <th>{{ translate('Next') }}</th>
                            <th>{{ translate('Urgency') }}</th>
                            <th>{{ translate('Taken_By') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th>{{ translate('Via') }}</th>
                            <th class="text-end">{{ translate('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @if(!empty($hasScheduledFollowup))
                        @php
                            $scheduledAt = $lead->next_followup_at;
                            $scheduledUrgency = $lead->followups->first()?->urgency ?: 'medium';
                            $scheduledIsOverdue = $pendingFollowupIsOverdue ?? false;
                            $scheduledIsDue = ! $scheduledIsOverdue && ($followupNeedsAttention ?? false);
                        @endphp
                        <tr class="lead-followup-row lead-followup-row--scheduled">
                            <td class="text-nowrap">{{ $scheduledAt?->format('j M, g:i A') ?? '—' }}</td>
                            <td class="text-nowrap">—</td>
                            <td class="text-nowrap">—</td>
                            <td class="text-nowrap">—</td>
                            <td><span class="chip chip--{{ $scheduledUrgency === 'high' ? 'danger' : ($scheduledUrgency === 'low' ? 'primary' : 'warning') }}">{{ translate(ucfirst($scheduledUrgency)) }}</span></td>
                            <td>—</td>
                            <td>
                                @if($scheduledIsOverdue)
                                    <span class="chip chip--danger">{{ translate('Missed_Follow_up') }}</span>
                                @elseif($scheduledIsDue)
                                    <span class="chip chip--warning">{{ translate('Follow_up_due') }}</span>
                                @else
                                    <span class="chip chip--info">{{ translate('Scheduled') }}</span>
                                @endif
                            </td>
                            <td class="text-nowrap">—</td>
                            <td class="text-end text-nowrap">
                                @can('lead_update')
                                    <button type="button"
                                            class="ld-btn ld-btn-warning btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#addFollowupModal"
                                            data-followup-mode="take">
                                        {{ translate('Take') }}
                                    </button>
                                @endcan
                            </td>
                        </tr>
                    @endif
                    @foreach($lead->followups as $followup)
                        @php
                            $delayMeta = $followupDelayMeta[$followup->id] ?? null;
                            $dueAt = $delayMeta['due_at'] ?? null;
                            $fuUrgency = $followup->urgency ?: 'medium';
                        @endphp
                        <tr class="lead-followup-row {{ $loop->even ? 'lead-followup-row--alt' : '' }}">
                            <td class="text-nowrap">{{ $dueAt?->format('j M, g:i A') ?? '—' }}</td>
                            <td class="text-nowrap">{{ $followup->followup_at?->format('j M, g:i A') ?? ($followup->isRescheduled() ? $followup->created_at?->format('j M, g:i A') : '—') }}</td>
                            <td class="lead-followup-delay-cell">
                                @php $rescheduleWasMissed = $followup->isRescheduled() && ($delayMeta['on_time'] ?? null) === false; @endphp
                                @if($rescheduleWasMissed)
                                    <span class="chip chip--danger" title="{{ translate('Delayed_by') }} {{ $delayMeta['delay_label'] }}">{{ translate('Missed_Follow_up') }}</span>
                                    <span class="chip chip--info">{{ translate('Rescheduled') }}</span>
                                @elseif($delayMeta && $dueAt && ! $followup->isRescheduled())
                                    @if(! empty($delayMeta['early_label']))
                                        <span class="chip chip--info">{{ translate('Taken_before') }} {{ $delayMeta['early_label'] }}</span>
                                    @elseif($delayMeta['on_time'])
                                        <span class="chip chip--success">{{ translate('On_time') }}</span>
                                    @else
                                        <span class="chip chip--danger" title="{{ translate('Delayed_by') }} {{ $delayMeta['delay_label'] }}">{{ translate('Delayed_by') }} {{ $delayMeta['delay_label'] }}</span>
                                    @endif
                                @elseif($followup->isRescheduled())
                                    <span class="chip chip--info">{{ translate('Rescheduled') }}</span>
                                @else — @endif
                            </td>
                            <td class="text-nowrap">{{ $followup->next_followup_at?->format('j M, g:i A') ?? '—' }}</td>
                            <td><span class="chip chip--{{ $fuUrgency === 'high' ? 'danger' : ($fuUrgency === 'low' ? 'primary' : 'warning') }}">{{ translate(ucfirst($fuUrgency)) }}</span></td>
                            <td class="lead-followup-by-cell">
                                @if($followup->createdBy)
                                    @php $fuUser = $followup->createdBy; $fuName = trim(($fuUser->first_name ?? '') . ' ' . ($fuUser->last_name ?? '')); @endphp
                                    <span title="{{ $fuName ?: $fuUser->email }}">{{ $fuName ?: $fuUser->email }}</span>
                                @else — @endif
                            </td>
                            <td>
                                @if($followup->isRescheduled() && ($delayMeta['on_time'] ?? null) === false)
                                    <span class="chip chip--danger">{{ translate('Missed_Follow_up') }}</span>
                                @endif
                                <span class="chip chip--{{ $followup->isRescheduled() ? 'info' : 'success' }}">{{ $followup->followupStatusLabel() }}</span>
                            </td>
                            <td class="text-nowrap">{{ $followup->contactChannelLabel() ?? '—' }}</td>
                            <td class="text-end text-nowrap">
                                @can('lead_update')
                                    @php
                                        $followupDeleteLabel = trim(
                                            ($followup->due_followup_at?->format('d M Y, h:i A') ?? '')
                                            .' · '.$followup->followupStatusLabel()
                                        );
                                    @endphp
                                    <div class="d-inline-flex flex-wrap justify-content-end align-items-center gap-1">
                                        <button type="button"
                                                class="ld-btn ld-btn-icon js-edit-lead-followup-btn"
                                                title="{{ translate('Edit') }}"
                                                aria-label="{{ translate('Edit') }}"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editLeadFollowupModal"
                                                data-followup-id="{{ $followup->id }}"
                                                data-url="{{ route('admin.lead.followups.edit', [$lead->id, $followup->id]) }}"
                                                data-status="{{ $followup->followup_status }}"
                                                data-date="{{ ($followup->due_followup_at ?? $followup->followup_at)?->format('Y-m-d\TH:i') }}"
                                                data-followup-at="{{ $followup->followup_at?->format('Y-m-d\TH:i') }}"
                                                data-channel="{{ $followup->contact_channel }}"
                                                data-urgency="{{ $followup->urgency ?: 'medium' }}"
                                                data-remarks="{{ $followup->remarks }}"
                                                data-next-at="{{ $followup->next_followup_at?->format('Y-m-d\TH:i') }}"
                                                data-next-reason="{{ $followup->next_followup_reason }}">
                                            <span class="material-icons" aria-hidden="true">edit</span>
                                        </button>
                                        <button type="button"
                                                class="ld-btn ld-btn-icon ld-btn-icon--danger js-delete-lead-followup-btn"
                                                title="{{ translate('Delete') }}"
                                                aria-label="{{ translate('Delete') }}"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteLeadFollowupModal"
                                                data-url="{{ route('admin.lead.followups.destroy', [$lead->id, $followup->id]) }}"
                                                data-label="{{ $followupDeleteLabel }}">
                                            <span class="material-icons" aria-hidden="true">delete_outline</span>
                                        </button>
                                    </div>
                                @else
                                    —
                                @endcan
                            </td>
                        </tr>
                        <tr class="lead-followup-remarks-row {{ $loop->even ? 'lead-followup-remarks-row--alt' : '' }}">
                            <td colspan="9" class="lead-followup-remarks-cell">
                                <div class="lead-followup-remarks-block">
                                    <span class="lead-followup-remarks-label">{{ translate('Remarks') }}:</span>
                                    <span class="lead-followup-remarks-text">{{ $followup->remarks ?: '—' }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        </div>

        <div class="activity-table-section activity-table-section--changes" @if(in_array($activityTab, ['followup', 'call'], true)) style="display:none;" @endif>
        <p class="table-section-label mb-0 border-top">{{ translate('Change_History') }}</p>
        @if(isset($changeLogs) && $changeLogs->isNotEmpty())
            <div class="table-responsive">
                <table class="data-table lead-change-history-table mb-0">
                    <thead>
                        <tr>
                            <th>{{ translate('Field') }}</th>
                            <th>{{ translate('Changed_from') }}</th>
                            <th>{{ translate('Changed_to') }}</th>
                            <th>{{ translate('Date_Time') }}</th>
                            <th>{{ translate('Edited_by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @php $changeRowIndex = 0; @endphp
                    @foreach($changeLogs as $log)
                        @php
                            $editorName = '—';
                            if ($log->changedByUser) {
                                $cb = $log->changedByUser;
                                $cbName = trim(($cb->first_name ?? '') . ' ' . ($cb->last_name ?? ''));
                                $editorName = $cbName ?: $cb->email;
                            }
                            $loggedAt = $log->created_at?->format('d M Y, h:i A') ?? '—';
                            $changes = $log->changes ?? [];
                        @endphp
                        @forelse($changes as $fieldKey => $change)
                            <tr class="lead-change-history-row {{ $changeRowIndex % 2 === 1 ? 'lead-change-history-row--alt' : '' }}">
                                <td>{{ translate($change['label'] ?? $fieldKey) }}</td>
                                <td class="text-muted">{{ $change['old'] ?? '—' }}</td>
                                <td>
                                    {{ $change['new'] ?? '—' }}
                                    @if(!empty($change['reason']))
                                        <div class="small text-muted mt-1">{{ translate('Reason') }}: {{ $change['reason'] }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">{{ $loggedAt }}</td>
                                <td>{{ $editorName }}</td>
                            </tr>
                            @php $changeRowIndex++; @endphp
                        @empty
                            <tr class="lead-change-history-row {{ $changeRowIndex % 2 === 1 ? 'lead-change-history-row--alt' : '' }}">
                                <td colspan="3" class="text-muted">—</td>
                                <td class="text-nowrap">{{ $loggedAt }}</td>
                                <td>{{ $editorName }}</td>
                            </tr>
                            @php $changeRowIndex++; @endphp
                        @endforelse
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-muted small px-3 py-2 mb-0">{{ translate('No_changes_recorded_yet') }}</p>
        @endif
        </div>

        <div class="activity-table-section activity-table-section--calls" @if($activityTab !== 'call') style="display:none;" @endif>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 pt-3 pb-0 border-top">
            <p class="table-section-label mb-0">{{ translate('Call_Logs') }}</p>
            <button type="button"
                    class="ld-btn ld-btn-primary js-add-call-log-btn"
                    data-bs-toggle="modal"
                    data-bs-target="#addCallLogModal">
                <span class="material-icons" aria-hidden="true">add_call</span>
                {{ translate('Add_Call_Log') }}
            </button>
        </div>
        @if(($callLogs ?? collect())->isEmpty())
            <p class="text-muted small px-3 py-2 mb-0">{{ translate('No_call_logs_yet') }}</p>
        @else
            <div class="table-responsive">
                <table class="data-table lead-call-log-table mb-0">
                    <thead>
                        <tr>
                            <th>{{ translate('User_details') }}</th>
                            <th>{{ translate('When_You_Called') }}</th>
                            <th>{{ translate('Duration') }}</th>
                            <th>{{ translate('Agent') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th>{{ translate('Remarks') }}</th>
                            <th>{{ translate('Recording') }}</th>
                            @can('lead_update')
                                <th class="text-end">{{ translate('Actions') }}</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($callLogs as $callLog)
                        @php
                            $calledAt = $callLog['called_at'] ?? null;
                            $callLogFollowup = ($callLog['type'] ?? '') === 'followup' ? ($callLog['followup'] ?? null) : null;
                            $superfone = $callLog['superfone'] ?? null;
                            $hasRecording = ($callLog['type'] ?? '') === 'initial'
                                ? ($lead->hasInitialCallRecording() && $lead->initial_call_recording_url)
                                : ($callLogFollowup?->hasRecording() && $callLogFollowup?->recording_url);
                            $superfoneRecording = $superfone && ($superfone->hasRecording() || $superfone->recording_url);
                            $canManageCallLog = $callLogFollowup && ! $superfone && auth()->user()?->can('lead_update');
                            $partyType = $callLog['called_party_type'] ?? \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_CUSTOMER;
                            $partyLabel = match ($partyType) {
                                \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_PROVIDER => translate('Provider'),
                                \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_OTHER => translate('Other'),
                                default => translate('Customer'),
                            };
                            $agentName = '';
                            $durationLabel = '—';
                            $statusLabel = null;
                            $statusClass = 'chip--info';
                            $displayRemarks = trim((string) ($callLog['remarks'] ?? ''));
                            if ($superfone) {
                                $agentName = trim((string) ($superfone->staff_name ?? ''));
                                $durationLabel = $superfone->durationLabel();
                                $outcome = $superfone->outcome ?: 'unknown';
                                if ($outcome === 'missed' && $superfone->direction === 'OUTBOUND') {
                                    $outcome = 'unanswered';
                                }
                                $statusLabel = $superfone->outcomeLabel();
                                $statusClass = match ($outcome) {
                                    'answered' => 'chip--success',
                                    'missed' => 'chip--danger',
                                    'unanswered' => 'chip--warning',
                                    default => 'chip--info',
                                };
                                $kept = [];
                                foreach (preg_split("/\r\n|\n|\r/", $displayRemarks) ?: [] as $line) {
                                    $trimmed = trim($line);
                                    if ($trimmed === '') {
                                        if ($kept !== []) {
                                            $kept[] = '';
                                        }
                                        continue;
                                    }
                                    if (preg_match('/^(Superfone\s|Answered\b|Unanswered\b|Missed\b|Ended\s|Agent:\s|Provider:\s)/i', $trimmed)) {
                                        continue;
                                    }
                                    if ($superfone->disposition && strcasecmp($trimmed, (string) $superfone->disposition) === 0) {
                                        continue;
                                    }
                                    $kept[] = $trimmed;
                                }
                                $displayRemarks = trim(implode("\n", $kept));
                                if ($displayRemarks === '') {
                                    $displayRemarks = trim((string) ($superfone->summary_text ?? ''));
                                }
                            } elseif ($callLogFollowup) {
                                $creator = $callLogFollowup->createdBy;
                                $agentName = trim((string) (($creator->first_name ?? '').' '.($creator->last_name ?? '')));
                                if ($agentName === '') {
                                    $agentName = trim((string) ($creator->email ?? ''));
                                }
                                $durationLabel = $callLogFollowup->callDurationLabel();
                                if ($callLogFollowup->callStatusShortLabel()) {
                                    $statusLabel = $callLogFollowup->callStatusShortLabel();
                                    $statusClass = $callLogFollowup->callStatusTone() === 'ok' ? 'chip--success' : 'chip--warning';
                                } else {
                                    $statusLabel = match ($callLogFollowup->followup_status) {
                                        \Modules\LeadManagement\Entities\LeadFollowup::STATUS_TAKEN => translate('Taken'),
                                        \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE => translate('Cannot_take_now'),
                                        default => null,
                                    };
                                    $statusClass = $callLogFollowup->followup_status === \Modules\LeadManagement\Entities\LeadFollowup::STATUS_RESCHEDULE
                                        ? 'chip--warning'
                                        : 'chip--success';
                                }
                            }
                            $manualMediumLabel = (!$superfone && $callLogFollowup) ? $callLogFollowup->callMediumLabel() : null;
                            $manualDirectionLabel = (!$superfone && $callLogFollowup) ? $callLogFollowup->callDirectionLabel() : null;
                            $manualIsConference = $callLogFollowup ? $callLogFollowup->isConferenceCall() : false;
                            $manualConfSummary = $manualIsConference ? $callLogFollowup->conferenceSummaryLabel() : null;
                            $manualFromNumber = (!$superfone && $callLogFollowup) ? trim((string) ($callLogFollowup->called_from_number ?? '')) : '';
                            $manualWaLabel = (!$superfone && $callLogFollowup) ? $callLogFollowup->whatsappStatusLabel() : null;
                            $manualWaClass = match ($callLogFollowup?->whatsapp_status) {
                                'sent', 'already_sent' => 'chip--success',
                                'failed' => 'chip--danger',
                                'skipped' => 'chip--warning',
                                default => 'chip--info',
                            };
                        @endphp
                        <tr class="lead-call-log-row {{ $loop->even ? 'lead-call-log-row--alt' : '' }}">
                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <div class="d-flex flex-wrap gap-1">
                                        @if($superfone)
                                            <span class="chip {{ $superfone->direction === 'OUTBOUND' ? 'chip--info' : 'chip--success' }}">
                                                {{ $superfone->direction === 'OUTBOUND' ? translate('Outbound') : translate('Inbound') }}
                                            </span>
                                            @if($manualIsConference)
                                                <span class="chip chip--warning">Conference</span>
                                            @endif
                                        @elseif($manualMediumLabel || $manualDirectionLabel || $manualIsConference)
                                            @if($manualMediumLabel)
                                                <span class="chip chip--info">{{ $manualMediumLabel }}</span>
                                            @endif
                                            @if($manualDirectionLabel)
                                                <span class="chip {{ $callLogFollowup->call_direction === 'inbound' ? 'chip--success' : 'chip--info' }}">{{ $manualDirectionLabel }}</span>
                                            @endif
                                            @if($manualIsConference)
                                                <span class="chip chip--warning">Conference</span>
                                            @endif
                                        @endif
                                        @if(!$manualIsConference)
                                            <span class="chip chip--primary">{{ $partyLabel }}</span>
                                        @endif
                                    </div>
                                    @if($manualConfSummary)
                                        <span class="small fw-semibold">{{ $manualConfSummary }}</span>
                                    @else
                                        <span>{{ $callLog['called_name'] ?: '—' }}</span>
                                    @endif
                                    @if(!empty($callLog['called_number']))
                                        <span class="text-muted small">{{ $callLog['called_number'] }}</span>
                                    @endif
                                    @if($manualFromNumber !== '')
                                        <span class="text-muted small">From: {{ $manualFromNumber }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-nowrap">
                                @if($superfone)
                                    {{ $superfone->started_at?->format('d M Y, h:i A') ?? ($calledAt?->format('d M Y, h:i A') ?? '—') }}
                                @else
                                    {{ $calledAt?->format('d M Y, h:i A') ?? '—' }}
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $durationLabel }}</td>
                            <td>{{ $agentName !== '' ? $agentName : '—' }}</td>
                            <td class="text-nowrap">
                                <div class="d-flex flex-column gap-1 align-items-start">
                                    @if($statusLabel)
                                        <span class="chip {{ $statusClass }}">{{ $statusLabel }}</span>
                                    @else
                                        —
                                    @endif
                                    @if($manualWaLabel)
                                        <span class="chip {{ $manualWaClass }}"
                                              @if(!empty($callLogFollowup->whatsapp_skip_reason)) title="{{ $callLogFollowup->whatsapp_skip_reason }}" @elseif(!empty($callLogFollowup->whatsapp_error)) title="{{ $callLogFollowup->whatsapp_error }}" @endif>
                                            {{ $manualWaLabel }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="call-log-remarks">{{ $displayRemarks !== '' ? $displayRemarks : '—' }}</td>
                            <td class="text-nowrap">
                                @if($hasRecording && $callLogFollowup)
                                    <button type="button" class="ld-btn ld-btn-outline voice-call-details-toggle" aria-expanded="false">{{ translate('View') }}</button>
                                @elseif($superfoneRecording)
                                    <a class="ld-btn ld-btn-outline" href="{{ route('admin.calls.show', $superfone) }}">{{ translate('View') }}</a>
                                @else — @endif
                            </td>
                            @can('lead_update')
                                <td class="text-end text-nowrap">
                                    @if($superfone || $canManageCallLog)
                                        <div class="d-inline-flex align-items-center gap-1">
                                            @if($superfone)
                                                <a class="btn btn-sm btn-link p-0" href="{{ route('admin.calls.show', $superfone) }}" title="{{ translate('Call_details') }}">
                                                    <span class="material-icons" aria-hidden="true">open_in_new</span>
                                                </a>
                                                @if($superfone->wrapupStatus() === 'wrapped')
                                                    <button type="button"
                                                            class="btn btn-sm btn-link p-0"
                                                            title="{{ translate('Edit_wrap_up') }}"
                                                            data-call-wrapup-modal="{{ route('admin.calls.wrap-up.modal', $superfone) }}"
                                                            data-call-wrapup-id="{{ $superfone->id }}">
                                                        <span class="material-icons" aria-hidden="true">edit</span>
                                                    </button>
                                                @endif
                                                @if(
                                                    $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER
                                                    && ! $superfone->provider_id
                                                    && ($callLog['called_party_type'] ?? '') !== \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_PROVIDER
                                                    && auth()->user()?->can('lead_update')
                                                )
                                                    <button type="button"
                                                            class="btn btn-sm btn-link p-0 js-superfone-conference"
                                                            title="Mark conference"
                                                            data-call-id="{{ $superfone->id }}"
                                                            data-action="{{ route('admin.calls.wrap-up.conference', $superfone) }}"
                                                            data-customer-name="{{ $lead->name ?: 'Customer' }}"
                                                            data-customer-phone="{{ $lead->phone_number ?: $superfone->customer_phone }}"
                                                            data-customer-id="{{ $lead->id }}"
                                                            data-providers='@json($manualIsConference ? collect($callLogFollowup->conferenceParticipantList())->where("type", "provider")->values() : [])'>
                                                        <span class="material-icons" aria-hidden="true">groups</span>
                                                    </button>
                                                @endif
                                            @endif
                                            @if($canManageCallLog)
                                            <button type="button"
                                                    class="btn btn-sm btn-link p-0 js-edit-call-log-btn"
                                                    title="{{ translate('Edit') }}"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#addCallLogModal"
                                                    data-followup-id="{{ $callLogFollowup->id }}"
                                                    data-party-type="{{ $callLogFollowup->called_party_type ?: \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_CUSTOMER }}"
                                                    data-provider-id="{{ $callLogFollowup->called_provider_id }}"
                                                    data-called-name="{{ $callLogFollowup->called_name }}"
                                                    data-called-number="{{ $callLogFollowup->called_number }}"
                                                    data-called-at="{{ ($callLogFollowup->followup_at ?? $callLogFollowup->created_at)?->format('Y-m-d\TH:i') }}"
                                                    data-remarks="{{ $callLogFollowup->remarks }}"
                                                    data-call-medium="{{ \Modules\LeadManagement\Services\ManualCallLogWrapupService::normalizeCallSource($callLogFollowup->call_medium) }}"
                                                    data-called-from-number="{{ $callLogFollowup->called_from_number }}"
                                                    data-call-direction="{{ $callLogFollowup->call_direction }}"
                                                    data-call-format="{{ \Modules\LeadManagement\Services\ManualCallLogWrapupService::normalizeCallFormat($callLogFollowup->call_format, $callLogFollowup->call_medium) }}"
                                                    data-conference-participants="{{ json_encode($callLogFollowup->conferenceParticipantList()) }}"
                                                    data-call-status="{{ $callLogFollowup->call_status }}"
                                                    data-duration-seconds="{{ $callLogFollowup->call_duration_seconds }}"
                                                    data-whatsapp-status-label="{{ $callLogFollowup->whatsappStatusLabel() }}"
                                                    data-whatsapp-skip-reason="{{ $callLogFollowup->whatsapp_skip_reason }}"
                                                    data-has-recording="{{ $callLogFollowup->hasRecording() ? '1' : '0' }}"
                                                    data-recording-name="{{ $callLogFollowup->recording_original_name }}">
                                                <span class="material-icons" aria-hidden="true">edit</span>
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-link text-danger p-0 js-delete-call-log-btn"
                                                    title="{{ translate('Delete') }}"
                                                    data-url="{{ route('admin.lead.call-logs.destroy', [$lead->id, $callLogFollowup->id]) }}">
                                                <span class="material-icons" aria-hidden="true">delete_outline</span>
                                            </button>
                                            @endif
                                        </div>
                                    @else
                                        —
                                    @endif
                                </td>
                            @endcan
                        </tr>
                        @if($hasRecording)
                            <tr class="voice-call-details-row d-none">
                                <td colspan="{{ auth()->user()?->can('lead_update') ? 8 : 7 }}" class="p-0 border-0">
                                    @if(($callLog['type'] ?? '') === 'initial')
                                        @include('leadmanagement::admin.leads.partials._initial_call_recording_details_panel', ['lead' => $lead])
                                    @else
                                        @include('leadmanagement::admin.leads.partials._followup_recording_details_panel', ['followup' => $callLog['followup'], 'lead' => $lead])
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        </div>
    </div>

    <div class="proof-view {{ $activityTab === 'proof' ? 'is-visible' : '' }}" id="lead-activity-proof">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <p class="table-section-label mb-0">Other contact</p>
        </div>
        <p class="text-muted small mb-2">Add who we contacted, how, a note, and proof when it was not a recorded call.</p>
        @if(!empty($whatsappChatUrl) && !empty($whatsappWindowClosed))
            <a href="{{ $whatsappChatUrl }}" class="ld-btn ld-btn-outline mb-2" target="_blank" rel="noopener noreferrer">Re-open chat via Template</a>
        @endif
        @if($canEditProof)
            <form class="lead-proof-form" id="lead-proof-form" action="{{ route('admin.lead.progress.proof.store', $lead->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="lead-proof-who">Who</label>
                        <input name="contacted_who" id="lead-proof-who" class="form-control form-control-sm" maxlength="150" required placeholder="Who we contacted">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="lead-proof-channel">How</label>
                        <select name="channel" id="lead-proof-channel" class="form-select form-select-sm js-select">
                            @foreach($howSources as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="lead-proof-note">Note</label>
                        <input name="note" id="lead-proof-note" class="form-control form-control-sm" maxlength="500" placeholder="What happened?">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="lead-proof-file">Proof</label>
                        <input type="file" name="file" id="lead-proof-file" class="form-control form-control-sm" required accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.mp3,.m4a,.wav,.ogg,.aac,.webm,.mp4">
                    </div>
                </div>
                <div class="d-flex justify-content-end mt-2">
                    <button type="submit" class="ld-btn ld-btn-primary">Save other contact</button>
                </div>
                <div class="small mt-2 d-none" id="lead-proof-notice" role="status"></div>
            </form>
        @endif
        @if($proofs->isEmpty())
            <p class="text-muted small mb-0 mt-2">No other contact yet.</p>
        @else
            <div class="table-responsive mt-3">
                <table class="data-table mb-0">
                    <thead>
                        <tr>
                            <th>Who</th>
                            <th>How</th>
                            <th>Note</th>
                            <th>Proof</th>
                            <th>Saved</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($proofs as $proof)
                        <tr>
                            <td>{{ $proof->whoLabel() }}</td>
                            <td>{{ $C::label($C::PROOF_CHANNELS, $proof->channel) }}</td>
                            <td>{{ $proof->note ?: '—' }}</td>
                            <td><a href="{{ route('admin.lead.progress.proof.show', $proof->id) }}" target="_blank" rel="noopener">{{ $proof->original_name ?: 'Open file' }}</a></td>
                            <td class="text-nowrap">{{ $proof->created_at?->format('d M Y, h:i A') ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Comments panel (shown via filter) --}}
    <div class="comments-view {{ $activityTab === 'comment' ? 'is-visible' : '' }}" id="lead-activity-comments">
        <p class="text-muted small mb-2">{{ translate('Internal_comments_help') }}</p>
        <div class="lead-comments-list-wrap" id="leadCommentsListWrap">
            <div class="lead-comments-list" id="leadCommentsList">
                @forelse($sortedComments as $comment)
                    @include('leadmanagement::admin.leads.partials._comment-item', ['comment' => $comment, 'commentParser' => $commentParser])
                @empty
                    <div class="lead-comments-empty text-muted small" id="leadCommentsEmpty">{{ translate('No_comments_yet') }}</div>
                @endforelse
            </div>
        </div>

        @can('lead_update')
            <form method="POST"
                  action="{{ route('admin.lead.comments.store', $lead->id) }}"
                  id="leadCommentForm"
                  class="lead-comment-compose staff-chat-compose-wrap position-relative mt-2"
                  data-compose-plain="1"
                  enctype="multipart/form-data">
                @csrf
                @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                @include('leadmanagement::admin.leads.partials._comment-compose')
                <div class="ai-improvise-field">
                    <textarea name="body"
                              id="leadCommentBody"
                              class="form-control form-control-sm staff-chat-message-input staff-chat-compose-plain lead-comment-compose__input w-100"
                              rows="3"
                              maxlength="5000"
                              placeholder="{{ translate('Write_a_comment') }}"></textarea>
                    @include('adminmodule::partials._ai-improvise-button', [
                        'target' => '#leadCommentBody',
                        'context' => 'comment',
                    ])
                </div>
                @include('leadmanagement::admin.leads.partials._comment-attachments-compose')
                <div class="lead-comment-compose__footer d-flex flex-wrap align-items-center gap-2 pt-2">
                    <div class="lead-comment-compose__tags d-flex flex-wrap align-items-center gap-1">
                        <button type="button" class="btn btn-sm staff-tag-trigger staff-tag-btn staff-tag-btn-staff" data-tag-type="staff">
                            {{ translate('Staff') }}
                        </button>
                        <button type="button" class="btn btn-sm staff-tag-trigger staff-tag-btn staff-tag-btn-provider" data-tag-type="provider">
                            {{ translate('Provider') }}
                        </button>
                        <button type="button" class="btn btn-sm staff-tag-trigger staff-tag-btn staff-tag-btn-service" data-tag-type="service">
                            {{ translate('Service') }}
                        </button>
                    </div>
                    <span class="small text-muted lead-comment-compose__hint">{{ translate('Lead_comment_mention_hint') }}</span>
                    <button type="submit" class="ld-btn ld-btn-primary ms-auto flex-shrink-0">{{ translate('Add_Comment') }}</button>
                </div>
            </form>
        @endcan
    </div>
</section>

<div class="modal fade" id="superfone-conference-modal" tabindex="-1" aria-labelledby="superfone-conference-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="superfone-conference-title">Conference on this customer call</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="superfone-conference-form" method="post" data-provider-search-url="{{ route('admin.lead.search-providers') }}">
                @csrf
                <div class="modal-body">
                    <p class="text-muted small">Superfone only records the customer number. Choose the provider who joined this same call. The call then appears in the booking call log.</p>
                    <div class="mb-2" id="superfone-conference-customer"></div>
                    <label class="form-label" for="superfone-conference-provider">Provider <span class="text-danger">*</span></label>
                    <select id="superfone-conference-provider" class="form-control js-select js-select-manual" data-dropdown-parent="#superfone-conference-modal" data-placeholder="Search provider by name or phone">
                        <option value=""></option>
                    </select>
                    <p id="superfone-conference-error" class="text-danger small mt-2 mb-0" hidden></p>
                    <input type="hidden" name="conference_participants_json" id="superfone-conference-json">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn--primary">Save conference</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function ($) {
    if (!$) return;
    var modal = document.getElementById('superfone-conference-modal');
    var form = document.getElementById('superfone-conference-form');
    var select = document.getElementById('superfone-conference-provider');
    if (!modal || !form || !select) return;

    function initSelect() {
        var $select = $(select);
        if ($select.data('select2')) return;
        $select.select2({
            width: '100%',
            dropdownParent: $('#superfone-conference-modal'),
            placeholder: 'Search provider by name or phone',
            allowClear: true,
            minimumInputLength: 0,
            minimumResultsForSearch: 0,
            ajax: {
                url: form.getAttribute('data-provider-search-url'),
                dataType: 'json',
                delay: 200,
                data: function (params) { return { q: params.term || '' }; },
                processResults: function (data) { return { results: data.results || [] }; }
            }
        });
    }

    $(document).on('click', '.js-superfone-conference', function () {
        var btn = this;
        form.action = btn.getAttribute('data-action') || '';
        document.getElementById('superfone-conference-customer').textContent =
            (btn.getAttribute('data-customer-name') || 'Customer') + ' · ' + (btn.getAttribute('data-customer-phone') || '');
        form.dataset.customerName = btn.getAttribute('data-customer-name') || 'Customer';
        form.dataset.customerPhone = btn.getAttribute('data-customer-phone') || '';
        form.dataset.customerId = btn.getAttribute('data-customer-id') || '';
        initSelect();
        $(select).val(null).trigger('change');
        var providers = [];
        try { providers = JSON.parse(btn.getAttribute('data-providers') || '[]'); } catch (e) { providers = []; }
        if (providers[0] && providers[0].id) {
            var option = new Option(providers[0].name || 'Provider', providers[0].id, true, true);
            $(select).append(option).trigger('change');
        }
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var error = document.getElementById('superfone-conference-error');
        var providerId = $(select).val();
        if (!providerId) {
            if (error) {
                error.textContent = 'Select the provider who joined this call.';
                error.hidden = false;
            }
            return;
        }
        if (error) error.hidden = true;
        var payload = [
            { type: 'customer', id: form.dataset.customerId || null, name: form.dataset.customerName || 'Customer', phone: form.dataset.customerPhone || null },
            { type: 'provider', id: providerId }
        ];
        document.getElementById('superfone-conference-json').value = JSON.stringify(payload);
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().then(function (body) { return { ok: response.ok, body: body }; });
        }).then(function (result) {
            if (!result.ok) {
                if (error) {
                    error.textContent = (result.body && result.body.message) || 'Could not save the conference.';
                    error.hidden = false;
                }
                return;
            }
            window.location.reload();
        });
    });
})(window.jQuery);
</script>

@unless($lead->trashed())
<section class="panel delete-panel">
    <div class="panel__body py-3">
        <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteLeadModal">{{ translate('Delete_Lead') }}</button>
        <p class="text-muted small mt-2 mb-0">{{ translate('Deleted_leads_help') }}</p>
    </div>
</section>
@endunless
