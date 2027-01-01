@php
    $__awaitPayVariant = $awaitPaymentActionVariant ?? 'pill';
    $__canMarkAwaitPay = booking_can_mark_completed_awaiting_payment($booking);
    $__isAwaitPay = booking_is_completed_awaiting_payment($booking);
@endphp
@if($__canMarkAwaitPay)
    @if($__awaitPayVariant === 'stack')
        <button type="button" class="btn btn-outline-success w-100 booking-await-payment-btn">
            {{ translate('Mark_completed_await_payment') }}
        </button>
    @elseif($__awaitPayVariant === 'header')
        <button type="button" class="status-pill status-pill--success booking-await-payment-btn">
            {{ translate('Mark_completed_await_payment') }}
        </button>
    @else
        <button type="button" class="booking-status-pill booking-status-pill--success booking-await-payment-btn">
            {{ translate('Mark_completed_await_payment') }}
        </button>
    @endif
@endif
@if($__isAwaitPay && $__awaitPayVariant === 'stack')
    <p class="fz-12 text-muted mb-0">{{ translate('Completed_awaiting_payment_help') }}</p>
@endif
