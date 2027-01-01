@if(!empty($sidebarDemoMode))
    <span id="booking-status-overview-badge" class="d-inline-block mb-2">
        @include('bookingmodule::admin.booking.partials._booking-list-status-badge', ['booking' => $booking])
    </span>
    @can('booking_can_manage_status')
        @if($bookingStatusChangeable ?? !$bookingNotEditable)
            @php
                $__canMarkOngoingBySchedule = booking_can_mark_ongoing_by_service_schedule($booking);
                $__ongoingBlockedBySchedule = in_array('ongoing', $__adminNextStatuses ?? [], true) && ! $__canMarkOngoingBySchedule;
                $__ongoingBlockedScheduleDate = null;
                if ($__ongoingBlockedBySchedule && ! empty($booking->service_schedule)) {
                    try {
                        $__ongoingBlockedScheduleDate = \Carbon\Carbon::parse($booking->service_schedule)->format('d M Y');
                    } catch (\Throwable $e) {
                        $__ongoingBlockedScheduleDate = null;
                    }
                }
                $__ongoingBlockedMessage = translate('Booking_ongoing_only_on_or_after_schedule_date');
                if ($__ongoingBlockedScheduleDate) {
                    $__ongoingBlockedMessage .= ' ('.$__ongoingBlockedScheduleDate.')';
                }
            @endphp
            <div class="d-flex flex-column gap-2 w-100" id="booking-status-overview-actions">
                @forelse ($__adminNextStatuses as $__nextSt)
                    @php
                        $__cashBlockTargets = ['pending', 'ongoing', 'completed'];
                        $__btnDisabled = $__overviewStatusCashBlock && in_array($__nextSt, $__cashBlockTargets, true);
                        if ($__nextSt === 'ongoing' && ! $__canMarkOngoingBySchedule) {
                            $__btnDisabled = true;
                        }
                        if (booking_status_requires_assigned_provider($__nextSt) && ! booking_has_assigned_provider($booking)) {
                            $__btnDisabled = true;
                        }
                        if ($__nextSt === 'completed' && ! booking_can_be_completed($booking)) {
                            $__btnDisabled = true;
                        }
                        $__btnDisabledTitle = translate('Not available for this booking');
                        if ($__nextSt === 'ongoing' && ! $__canMarkOngoingBySchedule) {
                            $__btnDisabledTitle = $__ongoingBlockedMessage;
                        } elseif (booking_status_requires_assigned_provider($__nextSt) && ! booking_has_assigned_provider($booking)) {
                            $__btnDisabledTitle = translate('Assign_provider_before_accept_or_ongoing');
                        }
                        $__btnClass = match ($__nextSt) {
                            'completed' => 'btn-success',
                            'on_hold' => 'btn-warning',
                            'canceled', 'cancelled' => 'btn-outline-danger',
                            default => 'btn--primary',
                        };
                        $__pillLabel = match ($__nextSt) {
                            'accepted' => translate('Accept_Booking'),
                            'pending' => in_array($__overviewSt, ['canceled', 'cancelled'], true)
                                ? translate('Restore_to_pending')
                                : translate('Mark_as_Pending'),
                            'ongoing' => booking_is_completed_awaiting_payment($booking) ? translate('Resume_as_ongoing') : translate('Mark_as_Ongoing'),
                            'on_hold' => $__overviewSt === 'ongoing' ? translate('Hold_after_visit') : translate('Put_on_hold'),
                            'completed' => translate('Complete_Booking'),
                            'canceled', 'cancelled' => translate('Cancel_Booking'),
                            default => ucwords(str_replace('_', ' ', $__nextSt)),
                        };
                    @endphp
                    <span class="booking-status-btn-wrap booking-status-btn-wrap--stack">
                        <button type="button" class="btn {{ $__btnClass }} w-100 booking-status-overview-btn{{ $__btnDisabled ? ' is-disabled' : '' }}" data-status="{{ $__nextSt }}"
                            @if($__nextSt === 'ongoing') data-can-mark-ongoing="{{ $__canMarkOngoingBySchedule ? '1' : '0' }}" @endif
                            @if($__btnDisabled) disabled aria-disabled="true" @endif>{{ $__pillLabel }}</button>
                        @if($__btnDisabled)
                            <button type="button"
                                class="booking-status-disabled-info"
                                data-disabled-reason="{{ $__btnDisabledTitle }}"
                                aria-label="{{ translate('Why_is_this_disabled') }}">
                                <span class="material-icons" aria-hidden="true">info</span>
                            </button>
                        @endif
                    </span>
                @empty
                    <p class="fz-12 text-muted mb-0">{{ translate('No_status_changes_available') }}</p>
                @endforelse
                @include('bookingmodule::admin.booking.partials._booking-await-payment-actions', ['booking' => $booking, 'awaitPaymentActionVariant' => 'stack'])
                @if((int)($booking->is_repeated ?? 0) === 0 && ($__overviewSt === 'ongoing' || booking_on_hold_is_after_visit_from_ongoing($booking)))
                    <button type="button" class="btn btn-outline-secondary w-100" data-bs-toggle="modal"
                        data-bs-target="#bookingFinancialSettlementModal">
                        {{ translate('Configure_special_scenarios') }}
                    </button>
                @endif
                @php
                    $__isSingle = (int) ($booking->is_repeated ?? 0) === 0;
                    $__isOngoingOrHoldAfterVisit = $__overviewSt === 'ongoing' || booking_on_hold_is_after_visit_from_ongoing($booking);
                    $__canDisputeCloseBtn = $__isSingle && $__isOngoingOrHoldAfterVisit && booking_admin_can_dispute_and_close($booking);
                    $__showResolveBookingBtn = $__isSingle && $booking->isOpenReopenTicket();
                    $__resolveDueRemaining = round((float) get_booking_admin_add_payment_remaining_amount($booking), 2);
                    $__resolveDueOutstanding = $__resolveDueRemaining > 0.009;
                @endphp
                @if($__canDisputeCloseBtn)
                    <button type="button" class="btn btn-outline-danger w-100" data-bs-toggle="modal"
                        data-bs-target="#reopenDisputeModal--{{ $booking->id }}">
                        {{ translate('Dispute_and_close') }}
                    </button>
                @endif
                @if($__showResolveBookingBtn)
                    <button type="button" class="btn btn-success w-100" data-bs-toggle="modal"
                        data-bs-target="#reopenResolveCompleteModal--{{ $booking->id }}"
                        @if($__resolveDueOutstanding) disabled title="{{ translate('Resolve_reopen_add_payment_first') }}" @endif>
                        {{ translate('Resolve_booking') }}
                    </button>
                @endif
            </div>
        @elseif($__overviewShowReopenInCard)
            <div class="d-flex flex-column gap-2 w-100" id="booking-status-overview-actions">
                <button type="button" class="btn btn-outline-secondary w-100" data-bs-toggle="modal"
                    data-bs-target="#bookingReopenModal--{{ $booking->id }}">
                    {{ translate('Reopen_Booking') }}
                </button>
                @if($booking->isOpenReopenTicket() && booking_admin_can_dispute_and_close($booking))
                    <button type="button" class="btn btn-outline-danger w-100" data-bs-toggle="modal"
                        data-bs-target="#reopenDisputeModal--{{ $booking->id }}">
                        {{ translate('Dispute_and_close') }}
                    </button>
                @endif
                @if($booking->canMarkReopenResolved())
                    <button type="button" class="btn btn-success w-100" data-bs-toggle="modal"
                        data-bs-target="#reopenResolveModal--{{ $booking->id }}">
                        {{ translate('Mark_as_Resolved') }}
                    </button>
                @endif
            </div>
        @else
            <p class="fz-12 text-muted mb-0">{{ translate('Status is fixed for this booking.') }}</p>
        @endif
    @else
        <p class="fz-12 text-muted mb-0">{{ translate('You do not have permission to change booking status.') }}</p>
    @endcan
@else
<div class="party-card party-card--status w-100">
    <div class="party-card__head">
        <span><span class="material-icons">flag</span> {{ translate('Booking_Status') }}</span>
        <div class="d-flex flex-wrap gap-1 align-items-center">
            @if($__showHeaderBookingCancelledWithRefunded && empty($__headerHasDisputedSnapshot))
                <span class="badge bg-danger fz-11">{{ translate('Booking_cancelled') }}</span>
            @endif
            <span id="booking-status-overview-badge">
                @include('bookingmodule::admin.booking.partials._booking-list-status-badge', ['booking' => $booking])
            </span>
            @include('bookingmodule::admin.booking.partials._booking-admin-status-tags', ['booking' => $booking, 'bookingStatusTagsVariant' => 'compact', 'bookingListTagStacked' => true])
        </div>
    </div>
    <div class="party-card__body party-card__body--status">
        @can('booking_can_manage_status')
            @if($bookingStatusChangeable ?? !$bookingNotEditable)
                @php
                    $__canMarkOngoingBySchedule = booking_can_mark_ongoing_by_service_schedule($booking);
                    $__ongoingBlockedBySchedule = in_array('ongoing', $__adminNextStatuses ?? [], true) && ! $__canMarkOngoingBySchedule;
                    $__ongoingBlockedScheduleDate = null;
                    if ($__ongoingBlockedBySchedule && ! empty($booking->service_schedule)) {
                        try {
                            $__ongoingBlockedScheduleDate = \Carbon\Carbon::parse($booking->service_schedule)->format('d M Y');
                        } catch (\Throwable $e) {
                            $__ongoingBlockedScheduleDate = null;
                        }
                    }
                    $__ongoingBlockedMessage = translate('Booking_ongoing_only_on_or_after_schedule_date');
                    if ($__ongoingBlockedScheduleDate) {
                        $__ongoingBlockedMessage .= ' ('.$__ongoingBlockedScheduleDate.')';
                    }
                @endphp
                <div class="d-flex flex-wrap gap-2 w-100" id="booking-status-overview-actions">
                    @forelse ($__adminNextStatuses as $__nextSt)
                        @php
                            $__cashBlockTargets = ['pending', 'ongoing', 'completed'];
                            $__btnDisabled = $__overviewStatusCashBlock && in_array($__nextSt, $__cashBlockTargets, true);
                            if ($__nextSt === 'ongoing' && ! $__canMarkOngoingBySchedule) {
                                $__btnDisabled = true;
                            }
                            if (booking_status_requires_assigned_provider($__nextSt) && ! booking_has_assigned_provider($booking)) {
                                $__btnDisabled = true;
                            }
                            if ($__nextSt === 'completed' && ! booking_can_be_completed($booking)) {
                                $__btnDisabled = true;
                            }
                            $__btnDisabledTitle = translate('Not available for this booking');
                            if ($__nextSt === 'ongoing' && ! $__canMarkOngoingBySchedule) {
                                $__btnDisabledTitle = $__ongoingBlockedMessage;
                            } elseif (booking_status_requires_assigned_provider($__nextSt) && ! booking_has_assigned_provider($booking)) {
                                $__btnDisabledTitle = translate('Assign_provider_before_accept_or_ongoing');
                            }
                            $__pillClass = match ($__nextSt) {
                                'accepted' => 'booking-status-pill--success',
                                'pending' => 'booking-status-pill--secondary',
                                'ongoing' => 'booking-status-pill--primary',
                                'on_hold' => 'booking-status-pill--warning',
                                'completed' => 'booking-status-pill--success',
                                'canceled', 'cancelled' => 'booking-status-pill--danger',
                                default => 'booking-status-pill--secondary',
                            };
                            $__pillLabel = match ($__nextSt) {
                                'accepted' => translate('Accept_Booking'),
                                'pending' => in_array($__overviewSt, ['canceled', 'cancelled'], true)
                                    ? translate('Restore_to_pending')
                                    : translate('Mark_as_Pending'),
                                'ongoing' => booking_is_completed_awaiting_payment($booking) ? translate('Resume_as_ongoing') : translate('Mark_as_Ongoing'),
                                'on_hold' => $__overviewSt === 'ongoing' ? translate('Hold_after_visit') : translate('Put_on_hold'),
                                'completed' => translate('Complete_Booking'),
                                'canceled', 'cancelled' => translate('Cancel_Booking'),
                                default => ucwords(str_replace('_', ' ', $__nextSt)),
                            };
                        @endphp
                        <span class="booking-status-btn-wrap">
                            <button type="button" class="booking-status-pill {{ $__pillClass }} booking-status-overview-btn{{ $__btnDisabled ? ' is-disabled' : '' }}" data-status="{{ $__nextSt }}"
                                @if($__nextSt === 'ongoing') data-can-mark-ongoing="{{ $__canMarkOngoingBySchedule ? '1' : '0' }}" @endif
                                @if($__btnDisabled) disabled aria-disabled="true" @endif>{{ $__pillLabel }}</button>
                            @if($__btnDisabled)
                                <button type="button"
                                    class="booking-status-disabled-info"
                                    data-disabled-reason="{{ $__btnDisabledTitle }}"
                                    aria-label="{{ translate('Why_is_this_disabled') }}">
                                    <span class="material-icons" aria-hidden="true">info</span>
                                </button>
                            @endif
                        </span>
                    @empty
                        <p class="fz-12 text-muted mb-0">{{ translate('No_status_changes_available') }}</p>
                    @endforelse
                    @include('bookingmodule::admin.booking.partials._booking-await-payment-actions', ['booking' => $booking, 'awaitPaymentActionVariant' => 'pill'])
                    @if((int)($booking->is_repeated ?? 0) === 0 && ($__overviewSt === 'ongoing' || booking_on_hold_is_after_visit_from_ongoing($booking)))
                        <button type="button" class="booking-status-pill booking-status-pill--info" data-bs-toggle="modal"
                            data-bs-target="#bookingFinancialSettlementModal">
                            {{ translate('Configure_special_scenarios') }}
                        </button>
                    @endif
                    @php
                        $__isSingle = (int) ($booking->is_repeated ?? 0) === 0;
                        $__isOngoingOrHoldAfterVisit = $__overviewSt === 'ongoing' || booking_on_hold_is_after_visit_from_ongoing($booking);
                        $__canDisputeCloseBtn = $__isSingle && $__isOngoingOrHoldAfterVisit && booking_admin_can_dispute_and_close($booking);
                        $__showResolveBookingBtn = $__isSingle && $booking->isOpenReopenTicket();
                        $__resolveDueRemaining = round((float) get_booking_admin_add_payment_remaining_amount($booking), 2);
                        $__resolveDueOutstanding = $__resolveDueRemaining > 0.009;
                    @endphp
                    @if($__canDisputeCloseBtn)
                        <button type="button" class="booking-status-pill booking-status-pill--danger" data-bs-toggle="modal"
                            data-bs-target="#reopenDisputeModal--{{ $booking->id }}">
                            {{ translate('Dispute_and_close') }}
                        </button>
                    @endif
                    @if($__showResolveBookingBtn)
                        <button type="button" class="booking-status-pill booking-status-pill--success" data-bs-toggle="modal"
                            data-bs-target="#reopenResolveCompleteModal--{{ $booking->id }}"
                            @if($__resolveDueOutstanding) disabled title="{{ translate('Resolve_reopen_add_payment_first') }}" @endif>
                            {{ translate('Resolve_booking') }}
                        </button>
                    @endif
                </div>
            @elseif($__overviewShowReopenInCard)
                <div class="d-flex flex-wrap gap-2 w-100" id="booking-status-overview-actions">
                    <button type="button" class="booking-status-pill booking-status-pill--secondary" data-bs-toggle="modal"
                        data-bs-target="#bookingReopenModal--{{ $booking->id }}">
                        {{ translate('Reopen_Booking') }}
                    </button>
                    @if($booking->isOpenReopenTicket() && booking_admin_can_dispute_and_close($booking))
                        <button type="button" class="booking-status-pill booking-status-pill--danger" data-bs-toggle="modal"
                            data-bs-target="#reopenDisputeModal--{{ $booking->id }}">
                            {{ translate('Dispute_and_close') }}
                        </button>
                    @endif
                    @if($booking->canMarkReopenResolved())
                        <button type="button" class="booking-status-pill booking-status-pill--success" data-bs-toggle="modal"
                            data-bs-target="#reopenResolveModal--{{ $booking->id }}">
                            {{ translate('Mark_as_Resolved') }}
                        </button>
                    @endif
                </div>
            @else
                <p class="fz-12 text-muted mb-0">{{ translate('Status is fixed for this booking.') }}</p>
            @endif
        @else
            <p class="fz-12 text-muted mb-0">{{ translate('You do not have permission to change booking status.') }}</p>
        @endcan
    </div>
</div>
@endif
