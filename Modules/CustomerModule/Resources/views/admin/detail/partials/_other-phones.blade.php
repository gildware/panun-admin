@php
    $customerOtherPhones = $customerOtherPhones ?? [];
    $canManageOtherPhones = auth()->user()?->can('customer_update') ?? false;
    $addUrl = $customer ? route('admin.customer.other-phone.store', $customer->id) : null;
    $removeUrl = $customer ? route('admin.customer.other-phone.destroy', $customer->id) : null;
    $removeConfirm = translate('Confirm_remove_other_phone_customer') ?: 'Remove this other phone from the customer?';
@endphp

@if($customer)
    <div class="customer-other-phones mt-2"
         data-add-url="{{ $addUrl }}"
         data-remove-url="{{ $removeUrl }}"
         data-remove-confirm="{{ $removeConfirm }}">
        <div class="text-muted small mb-1">{{ translate('Other_phones') ?: 'Other phones' }}</div>

        @if($customerOtherPhones === [])
            <div class="text-muted small mb-2">{{ translate('No_other_phones') ?: 'No other phones' }}</div>
        @else
            <ul class="list-unstyled mb-2">
                @foreach($customerOtherPhones as $otherPhone)
                    <li class="d-flex align-items-start justify-content-between gap-2 mb-2">
                        <div>
                            <a href="tel:{{ preg_replace('/\s+/', '', $otherPhone['display'] ?? '') }}">
                                {{ $otherPhone['display'] ?? $otherPhone['phone_digits'] }}
                            </a>
                            @if(!empty($otherPhone['linked_from_label']))
                                <div class="text-muted small">
                                    {{ translate('From_lead') ?: 'From lead' }}:
                                    @if(!empty($otherPhone['linked_from_lead_id']))
                                        <a href="{{ route('admin.lead.show', $otherPhone['linked_from_lead_id']) }}">{{ $otherPhone['linked_from_label'] }}</a>
                                    @else
                                        {{ $otherPhone['linked_from_label'] }}
                                    @endif
                                </div>
                            @endif
                        </div>
                        @if($canManageOtherPhones)
                            <form method="post" action="{{ $removeUrl }}" class="mb-0">
                                @csrf
                                <input type="hidden" name="phone" value="{{ $otherPhone['phone_digits'] }}">
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm customer-other-phone-remove"
                                        data-phone="{{ $otherPhone['phone_digits'] }}">
                                    {{ translate('Remove') }}
                                </button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if($canManageOtherPhones)
            <form method="post" action="{{ $addUrl }}" class="d-flex flex-wrap gap-2 align-items-center mb-0">
                @csrf
                <input type="text"
                       name="phone"
                       class="form-control form-control-sm"
                       inputmode="tel"
                       autocomplete="off"
                       placeholder="{{ translate('Add_other_phone') ?: 'Add other phone' }}"
                       maxlength="32"
                       required
                       style="max-width: 220px;">
                <button type="submit" class="btn btn--primary btn-sm">{{ translate('Add') }}</button>
            </form>
        @endif
    </div>

    @if($canManageOtherPhones)
        @once
            <script>
                (function () {
                    if (window.__customerOtherPhonesBound) return;
                    window.__customerOtherPhonesBound = true;

                    function confirmRemove(message) {
                        if (typeof Swal === 'undefined') {
                            return typeof window.adminConfirm === 'function'
                                ? window.adminConfirm(message, { danger: true })
                                : Promise.resolve(false);
                        }
                        return Swal.fire({
                            title: @json((translate('are_you_sure') ?: 'Are you sure') . '?'),
                            text: message,
                            type: 'warning',
                            showCancelButton: true,
                            cancelButtonColor: 'var(--bs-secondary)',
                            confirmButtonColor: 'var(--bs-primary)',
                            cancelButtonText: @json(translate('Cancel') ?: 'Cancel'),
                            confirmButtonText: @json(translate('Yes') ?: 'Yes'),
                            reverseButtons: true
                        }).then(function (result) {
                            return !!(result && (result.value || result.isConfirmed));
                        });
                    }

                    document.addEventListener('click', function (event) {
                        var removeBtn = event.target.closest('.customer-other-phone-remove');
                        if (!removeBtn) return;

                        var root = removeBtn.closest('.customer-other-phones');
                        if (!root) return;

                        event.preventDefault();
                        if (removeBtn.disabled) return;
                        removeBtn.disabled = true;
                        confirmRemove(root.getAttribute('data-remove-confirm') || 'Remove this other phone?')
                            .then(function (ok) {
                                if (!ok) {
                                    removeBtn.disabled = false;
                                    return;
                                }
                                var form = removeBtn.closest('form');
                                if (form) form.submit();
                            });
                    });
                })();
            </script>
        @endonce
    @endif
@endif
