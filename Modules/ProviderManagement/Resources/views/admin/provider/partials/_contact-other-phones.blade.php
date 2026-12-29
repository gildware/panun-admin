@php
    $providerOtherPhones = $providerOtherPhones ?? [];
    $otherPhoneAjax = (bool) ($otherPhoneAjax ?? false);
    $canManageOtherPhones = auth()->user()?->can('provider_update') ?? false;
    $addUrl = $provider ? route('admin.provider.other-phone.store', $provider->id) : null;
    $removeUrl = $provider ? route('admin.provider.other-phone.destroy', $provider->id) : null;
    $removeConfirm = translate('Confirm_remove_other_phone') ?: 'Remove this other phone from the provider?';
@endphp

@if($provider)
    <div class="provider-other-phones {{ $otherPhoneAjax ? 'mb-2' : 'mt-2' }}"
         data-ajax="{{ $otherPhoneAjax ? '1' : '0' }}"
         data-add-url="{{ $addUrl }}"
         data-remove-url="{{ $removeUrl }}"
         data-remove-confirm="{{ $removeConfirm }}">
        <div class="overview-muted-label mb-1">{{ translate('Other_phones') ?: 'Other phones' }}</div>

        @if($providerOtherPhones === [])
            <div class="text-muted small mb-2">{{ translate('No_other_phones') ?: 'No other phones' }}</div>
        @else
            <ul class="list-unstyled mb-2">
                @foreach($providerOtherPhones as $otherPhone)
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
                            @if($otherPhoneAjax)
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm provider-other-phone-remove"
                                        data-phone="{{ $otherPhone['phone_digits'] }}">
                                    {{ translate('Remove') }}
                                </button>
                            @else
                                <form method="post" action="{{ $removeUrl }}" class="mb-0">
                                    @csrf
                                    <input type="hidden" name="phone" value="{{ $otherPhone['phone_digits'] }}">
                                    <button type="button"
                                            class="btn btn-outline-danger btn-sm provider-other-phone-remove"
                                            data-phone="{{ $otherPhone['phone_digits'] }}">
                                        {{ translate('Remove') }}
                                    </button>
                                </form>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if($canManageOtherPhones)
            @if($otherPhoneAjax)
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <input type="tel"
                           class="form-control form-control-sm provider-other-phone-input"
                           placeholder="{{ translate('Add_other_phone') ?: 'Add other phone' }}"
                           maxlength="32"
                           style="max-width: 220px;">
                    <button type="button" class="btn btn--primary btn-sm provider-other-phone-add">
                        {{ translate('Add') }}
                    </button>
                </div>
            @else
                <form method="post" action="{{ $addUrl }}" class="d-flex flex-wrap gap-2 align-items-center mb-0">
                    @csrf
                    <input type="tel"
                           name="phone"
                           class="form-control form-control-sm"
                           placeholder="{{ translate('Add_other_phone') ?: 'Add other phone' }}"
                           maxlength="32"
                           required
                           style="max-width: 220px;">
                    <button type="submit" class="btn btn--primary btn-sm">{{ translate('Add') }}</button>
                </form>
            @endif
            <div class="text-danger small mt-1 provider-other-phone-error d-none"></div>
        @endif
    </div>

    @if($canManageOtherPhones)
        @once
            <script>
                (function () {
                    // Turbo re-runs inline scripts on every visit; bind the document listener only once.
                    if (window.__providerOtherPhonesBound) return;
                    window.__providerOtherPhonesBound = true;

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

                    function csrfToken() {
                        var meta = document.querySelector('meta[name="csrf-token"]');
                        return meta ? meta.getAttribute('content') : '';
                    }

                    function showError(root, message) {
                        var box = root.querySelector('.provider-other-phone-error');
                        if (!box) return;
                        box.textContent = message || '';
                        box.classList.toggle('d-none', !message);
                    }

                    function post(url, phone) {
                        return fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({ phone: phone })
                        }).then(function (response) {
                            return response.json().then(function (data) {
                                if (!response.ok) {
                                    throw new Error((data && (data.message || (data.errors && data.errors.phone && data.errors.phone[0]))) || 'Could not save other phone');
                                }
                                return data;
                            });
                        });
                    }

                    document.addEventListener('click', function (event) {
                        var addBtn = event.target.closest('.provider-other-phone-add');
                        var removeBtn = event.target.closest('.provider-other-phone-remove');
                        if (!addBtn && !removeBtn) return;

                        var root = event.target.closest('.provider-other-phones');
                        if (!root) return;
                        var isAjax = root.getAttribute('data-ajax') === '1';
                        if (addBtn && !isAjax) return;

                        event.preventDefault();
                        showError(root, '');

                        if (addBtn) {
                            var input = root.querySelector('.provider-other-phone-input');
                            var phone = input ? String(input.value || '').trim() : '';
                            if (!phone) {
                                showError(root, @json(translate('Invalid_phone_number') ?: 'Invalid phone number.'));
                                return;
                            }
                            addBtn.disabled = true;
                            post(root.getAttribute('data-add-url'), phone)
                                .then(function () { window.location.reload(); })
                                .catch(function (error) {
                                    addBtn.disabled = false;
                                    showError(root, error.message);
                                });
                            return;
                        }

                        if (removeBtn.disabled) return;
                        removeBtn.disabled = true;
                        confirmRemove(root.getAttribute('data-remove-confirm') || 'Remove this other phone?')
                            .then(function (ok) {
                                if (!ok) {
                                    removeBtn.disabled = false;
                                    return;
                                }
                                if (!isAjax) {
                                    var form = removeBtn.closest('form');
                                    if (form) form.submit();
                                    return;
                                }
                                post(root.getAttribute('data-remove-url'), removeBtn.getAttribute('data-phone'))
                                    .then(function () { window.location.reload(); })
                                    .catch(function (error) {
                                        removeBtn.disabled = false;
                                        showError(root, error.message);
                                    });
                            });
                    });
                })();
            </script>
        @endonce
    @endif
@endif
