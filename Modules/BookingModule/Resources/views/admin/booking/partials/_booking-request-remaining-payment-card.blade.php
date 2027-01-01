@php
    $__remainPayDue = round((float) ($adminAddPaymentRemainingCapacity ?? 0), 2);
    $__remainPayCanReceive = false;
    $__remainPayLink = null;
    $__remainPayShareUrl = '';
    $__remainPayPhone = trim((string) ($customerPhone ?? ''));
    $__remainPayOtherPhones = [];
    $__remainPayTableReady = class_exists(\Modules\PaymentModule\Entities\PaymentLink::class)
        && \Illuminate\Support\Facades\Schema::hasTable('payment_links');

    if ($__remainPayTableReady && class_exists(\Modules\PaymentModule\Services\PaymentLinkSettlementService::class)) {
        try {
            $__remainPaySettlement = app(\Modules\PaymentModule\Services\PaymentLinkSettlementService::class);
            $__remainPayDue = $__remainPaySettlement->bookingRemainingDue($booking);
            $__remainPayCanReceive = $__remainPaySettlement->bookingCanReceivePayment($booking);
        } catch (\Throwable $e) {
            $__remainPayCanReceive = $__remainPayDue >= 1;
        }
    }

    if ($__remainPayTableReady && ($__remainPayCanReceive || $__remainPayDue >= 1)) {
        $__remainPayLink = \Modules\PaymentModule\Entities\PaymentLink::query()
            ->where('purpose', \Modules\PaymentModule\Entities\PaymentLink::PURPOSE_BOOKING)
            ->where('context_type', 'booking')
            ->where('context_id', (string) $booking->id)
            ->where('status', \Modules\PaymentModule\Entities\PaymentLink::STATUS_PENDING)
            ->latest()
            ->first();
        if ($__remainPayLink && class_exists(\Modules\PaymentModule\Services\PaymentLinkService::class)) {
            try {
                $__remainPayLink = app(\Modules\PaymentModule\Services\PaymentLinkService::class)->refreshStatus($__remainPayLink);
            } catch (\Throwable $e) {
                // Keep the stored pending link if Razorpay cannot be reached.
            }
        }
        if ($__remainPayLink && ! $__remainPayLink->isPending()) {
            $__remainPayLink = null;
        }
        if ($__remainPayLink) {
            $__remainPayShareUrl = $__remainPayLink->shareUrl();
            if ($__remainPayPhone === '') {
                $__remainPayPhone = trim((string) ($__remainPayLink->payer_phone ?? ''));
            }
        }
    }

    $__remainPayLinkMatchesDue = $__remainPayLink
        && abs(round((float) $__remainPayLink->amount, 2) - $__remainPayDue) < 0.01;
    $__remainPayLinkStale = $__remainPayLink && ! $__remainPayLinkMatchesDue;

    if ($__remainPayPhone === '' && ! empty($booking->customer_id) && class_exists(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)) {
        $__remainPayPhone = trim((string) ($booking->customer->phone ?? ''));
    }
    if (! empty($booking->customer_id) && class_exists(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)) {
        try {
            foreach (app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)->displayForCustomer((string) $booking->customer_id) as $__remainPayPhoneRow) {
                $__remainPayOther = trim((string) ($__remainPayPhoneRow['display'] ?? $__remainPayPhoneRow['phone_digits'] ?? ''));
                if ($__remainPayOther !== '' && $__remainPayOther !== $__remainPayPhone) {
                    $__remainPayOtherPhones[] = $__remainPayOther;
                }
            }
        } catch (\Throwable $e) {
            $__remainPayOtherPhones = [];
        }
    }
    $__remainPayOtherPhones = array_values(array_unique($__remainPayOtherPhones));
    $__showRemainPayCard = $__remainPayTableReady
        && $__remainPayCanReceive
        && ($__remainPayDue >= 1 || $__remainPayLink);
@endphp

@if($__showRemainPayCard)
    <div class="party-card party-card--remain-pay mb-3" id="booking-request-remaining-payment">
        <div class="party-card__head">
            <span><span class="material-icons">link</span> {{ translate('Request_remaining_payment') }}</span>
            <span class="party-card__head-meta">
                @if($__remainPayLinkMatchesDue)
                    <span class="booking-remain-pay__badge">{{ translate('Pending') }} · {{ with_currency_symbol($__remainPayLink->amount) }}</span>
                @endif
                {{ translate('Due_amount') }} {{ with_currency_symbol($__remainPayDue) }}
            </span>
        </div>
        <div class="party-card__body booking-remain-pay">
            @can('payment_link_manage')
                @if($__remainPayLinkStale)
                    <div class="booking-remain-pay__stale">
                        <span>{{ translate('Request_remaining_payment_stale') }} {{ with_currency_symbol($__remainPayLink->amount) }}</span>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#bookingDeletePaymentLinkModal-{{ $booking->id }}">{{ translate('Delete_link') }}</button>
                    </div>
                @endif
                @if($__remainPayLinkMatchesDue && $__remainPayShareUrl !== '')
                    <div class="booking-remain-pay__share" data-remain-pay-wa data-send-url="{{ route('admin.payment-links.whatsapp', $__remainPayLink->id) }}">
                        <input type="text" class="form-control" id="booking-remain-pay-share" value="{{ $__remainPayShareUrl }}" readonly aria-label="{{ translate('Share_payment_link') }}">
                        <button type="button" class="btn btn--primary btn-sm" id="booking-remain-pay-copy">{{ translate('Copy') }}</button>
                        <button type="button" class="btn btn--primary btn-sm" id="booking-remain-pay-wa-send" data-phone="{{ $__remainPayPhone }}">{{ translate('WhatsApp') }}</button>
                        @foreach($__remainPayOtherPhones as $__remainPayOtherPhone)
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-remain-pay-wa-saved="{{ $__remainPayOtherPhone }}">{{ $__remainPayOtherPhone }}</button>
                        @endforeach
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="booking-remain-pay-wa-other-toggle">{{ translate('Other_number') }}</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#bookingDeletePaymentLinkModal-{{ $booking->id }}">{{ translate('Delete_link') }}</button>
                    </div>
                    <div class="booking-remain-pay__wa-other d-none" data-remain-pay-wa-other>
                        <input type="text" class="form-control" id="booking-remain-pay-wa-phone" maxlength="32" inputmode="tel" autocomplete="off" placeholder="{{ translate('Enter_the_other_customer_number') }}" aria-label="{{ translate('Other_number') }}">
                        <button type="button" class="btn btn--primary btn-sm" id="booking-remain-pay-wa-other-send">{{ translate('Send_WhatsApp') }}</button>
                    </div>
                @elseif($__remainPayDue >= 1)
                    <form method="POST" action="{{ route('admin.payment-links.store') }}" class="booking-remain-pay__form">
                        @csrf
                        <input type="hidden" name="purpose" value="booking">
                        <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                        <input type="hidden" name="return_booking_id" value="{{ $booking->id }}">
                        @if(request()->boolean('in_modal') || request()->boolean('inModal'))
                            <input type="hidden" name="in_modal" value="1">
                        @endif
                        <input type="number" name="amount" id="booking-remain-pay-amount" class="form-control booking-remain-pay__amount" min="1" max="{{ $__remainPayDue }}" step="0.01" value="{{ old('return_booking_id') == $booking->id && old('amount') !== null ? old('amount') : $__remainPayDue }}" required aria-label="{{ translate('Amount') }}" title="{{ translate('Due_amount') }} {{ with_currency_symbol($__remainPayDue) }}">
                        <input type="text" name="note" id="booking-remain-pay-note" class="form-control booking-remain-pay__note" maxlength="500" value="{{ old('return_booking_id') == $booking->id ? old('note') : '' }}" placeholder="{{ translate('Optional_purpose') }}" aria-label="{{ translate('Note') }}">
                        <button type="submit" class="btn btn--primary btn-sm">{{ translate('Generate_link') }}</button>
                    </form>
                @endif
            @else
                <p class="booking-remain-pay__help mb-0">{{ translate('Request_remaining_payment_no_permission') }}</p>
            @endcan
        </div>
    </div>

    @can('payment_link_manage')
        @if($__remainPayLink)
            <div class="modal fade" id="bookingDeletePaymentLinkModal-{{ $booking->id }}" tabindex="-1" aria-labelledby="bookingDeletePaymentLinkModalLabel-{{ $booking->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="bookingDeletePaymentLinkModalLabel-{{ $booking->id }}">{{ translate('Delete_link') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                        </div>
                        <div class="modal-body">
                            {{ translate('Delete_payment_link_confirm') }}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Keep_link') }}</button>
                            <form method="POST" action="{{ route('admin.payment-links.delete', $__remainPayLink->id) }}">
                                @csrf
                                <input type="hidden" name="return_booking_id" value="{{ $booking->id }}">
                                <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                                @if(request()->boolean('in_modal') || request()->boolean('inModal'))
                                    <input type="hidden" name="in_modal" value="1">
                                @endif
                                <button type="submit" class="btn btn-danger">{{ translate('Delete_link') }}</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endcan

    @push('script')
        <script>
            (function () {
                var copyBtn = document.getElementById('booking-remain-pay-copy');
                copyBtn?.addEventListener('click', async function () {
                    var input = document.getElementById('booking-remain-pay-share');
                    if (!input) return;
                    try {
                        await navigator.clipboard.writeText(input.value);
                    } catch (e) {
                        input.select();
                        document.execCommand('copy');
                    }
                    copyBtn.textContent = '{{ translate('Copied') }}';
                });

                var box = document.querySelector('[data-remain-pay-wa]');
                if (!box) return;
                var otherWrap = document.querySelector('[data-remain-pay-wa-other]');
                var otherInput = document.getElementById('booking-remain-pay-wa-phone');
                var otherToggle = document.getElementById('booking-remain-pay-wa-other-toggle');
                var defaultPhone = @json($__remainPayPhone);
                function sendWhatsApp(phone, btn) {
                    phone = (phone || '').trim();
                    if (!phone) {
                        if (window.toastr) toastr.error('{{ translate('Payment_link_whatsapp_phone_missing') }}');
                        if (otherInput) otherInput.focus();
                        return;
                    }
                    var fd = new FormData();
                    fd.append('phone', phone);
                    if (btn) btn.disabled = true;
                    fetch(box.getAttribute('data-send-url'), {
                        method: 'POST',
                        body: fd,
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    }).then(function (r) {
                        return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
                    }).then(function (res) {
                        if (btn) btn.disabled = false;
                        if (!res.ok || !res.j.success) {
                            var errs = res.j.errors ? Object.values(res.j.errors).flat() : [];
                            if (window.toastr) toastr.error(errs[0] || res.j.message || '{{ translate('Something went wrong. Please try again.') }}');
                            return;
                        }
                        if (btn) btn.textContent = '{{ translate('Sent') }}';
                        if (window.toastr) toastr.success(res.j.message || '{{ translate('Payment_link_whatsapp_sent') }}');
                    }).catch(function () {
                        if (btn) btn.disabled = false;
                        if (window.toastr) toastr.error('{{ translate('Something went wrong. Please try again.') }}');
                    });
                }
                document.getElementById('booking-remain-pay-wa-send')?.addEventListener('click', function () {
                    sendWhatsApp(this.getAttribute('data-phone') || defaultPhone, this);
                });
                box.querySelectorAll('[data-remain-pay-wa-saved]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        sendWhatsApp(btn.getAttribute('data-remain-pay-wa-saved'), btn);
                    });
                });
                otherToggle?.addEventListener('click', function () {
                    if (!otherWrap) return;
                    otherWrap.classList.toggle('d-none');
                    if (!otherWrap.classList.contains('d-none') && otherInput) otherInput.focus();
                });
                document.getElementById('booking-remain-pay-wa-other-send')?.addEventListener('click', function () {
                    sendWhatsApp(otherInput && otherInput.value, this);
                });
            })();
        </script>
    @endpush
@endif
