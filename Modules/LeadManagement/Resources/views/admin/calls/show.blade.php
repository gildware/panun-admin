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
    </script>
@endpush
