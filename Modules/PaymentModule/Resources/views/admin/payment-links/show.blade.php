@extends('adminmodule::layouts.new-master')

@section('title', translate('Payment_link_details'))

@section('content')
    <div class="main-content">
        <div class="container-fluid pl-page">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="page-title mb-0">{{ translate('Payment_link_details') }}</h2>
                    <p class="text-muted small mb-0">{{ $link->purposeLabel() }} · {{ with_currency_symbol($link->amount) }}</p>
                </div>
                <a href="{{ route('admin.payments.index', ['tab' => 'generate']) }}" class="btn btn-outline-primary btn-sm">{{ translate('Back') }}</a>
            </div>

            @if(session('success'))
                <div class="alert alert-success py-2">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
            @endif

            <div class="card mb-3">
                <div class="card-body">
                    <label class="form-label">{{ translate('Share_link') }}</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="share-link" value="{{ $link->shareUrl() }}" readonly>
                        <button type="button" class="btn btn--primary" id="copy-share-link">{{ translate('Copy') }}</button>
                    </div>
                    <p class="text-muted small mt-2 mb-0">{{ translate('Payment_link_share_hint') }}</p>
                    @if($link->canDelete())
                        <button type="button" class="btn btn-outline-danger btn-sm mt-3" data-bs-toggle="modal" data-bs-target="#cancelPaymentLinkModal">
                            {{ translate('Delete_link') }}
                        </button>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <tbody>
                        <tr><th>{{ translate('Status') }}</th><td>{{ translate(ucfirst($link->status)) }}</td></tr>
                        <tr><th>{{ translate('Purpose') }}</th><td>{{ $link->purposeLabel() }}</td></tr>
                        <tr><th>{{ translate('Amount') }}</th><td>{{ with_currency_symbol($link->amount) }}</td></tr>
                        <tr><th>{{ translate('Refunded') }}</th><td>{{ with_currency_symbol($link->refunded_amount ?? 0) }}</td></tr>
                        <tr><th>{{ translate('Refundable') }}</th><td>{{ with_currency_symbol($link->refundableAmount()) }}</td></tr>
                        <tr><th>{{ translate('Refund_status') }}</th><td>{{ $link->refund_status_label ?: '-' }}</td></tr>
                        <tr><th>{{ translate('Payer') }}</th><td>{{ $link->payer_name }} · {{ translate(ucfirst($link->payer_type)) }}</td></tr>
                        <tr><th>{{ translate('Phone') }}</th><td>{{ $link->payer_phone ?: '-' }}</td></tr>
                        @if(!empty($link->context_label))
                            <tr><th>{{ translate('Linked_record') }}</th><td><a href="{{ $link->context_url }}">{{ $link->context_label }}</a></td></tr>
                        @endif
                        @if(!empty($link->applied_booking_label))
                            <tr><th>{{ translate('Booking') }}</th><td><a href="{{ $link->applied_booking_url }}">{{ $link->applied_booking_label }}</a></td></tr>
                        @endif
                        <tr><th>{{ translate('Note') }}</th><td>{{ $link->note ?: '-' }}</td></tr>
                        <tr><th>{{ translate('Created_by') }}</th><td>{{ trim(($link->creator->first_name ?? '').' '.($link->creator->last_name ?? '')) ?: '-' }}</td></tr>
                        <tr><th>{{ translate('Created_at') }}</th><td>{{ $link->created_at?->format('d M Y, h:i A') }}</td></tr>
                        <tr><th>{{ translate('Expires') }}</th><td>{{ $link->expires_at?->format('d M Y, h:i A') }}</td></tr>
                        <tr><th>{{ translate('Paid_at') }}</th><td>{{ $link->paid_at?->format('d M Y, h:i A') ?: '-' }}</td></tr>
                        <tr><th>{{ translate('Razorpay_payment_id') }}</th><td>{{ $link->razorpay_payment_id ?: '-' }}</td></tr>
                        <tr><th>{{ translate('Razorpay_order_id') }}</th><td>{{ $link->razorpay_order_id ?: '-' }}</td></tr>
                        <tr><th>{{ translate('Razorpay_payment_link_id') }}</th><td>{{ $link->razorpay_payment_link_id ?: '-' }}</td></tr>
                        <tr><th>{{ translate('Razorpay_refund_id') }}</th><td>{{ $link->refund_id ?: ($link->razorpay_refund_id ?: '-') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @if($link->canDelete())
        <div class="modal fade pl-colored-modal" id="cancelPaymentLinkModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ translate('Delete_link') }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        {{ translate('Delete_payment_link_confirm') }}
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Keep_link') }}</button>
                        <form method="POST" action="{{ route('admin.payment-links.delete', $link->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-danger">{{ translate('Delete_link') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('css_or_js')
    <style>
        .pl-colored-modal .modal-header {
            background: linear-gradient(135deg, #1d4e89 0%, #16324f 100%);
            color: #fff;
            border: 0;
        }
        .pl-colored-modal .modal-title { color: #fff; font-weight: 700; }
        .pl-hint { color: #6b7280; font-size: 12px; }
        .pl-refund-summary { display: grid; gap: 6px; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 0.75rem 0.85rem; }
        .pl-refund-summary div { display: flex; justify-content: space-between; gap: 12px; font-size: 0.8rem; }
        .pl-refund-summary span { color: #6b7280; }
        .pl-refund-summary b { color: #111827; font-weight: 600; text-align: right; }
        .pl-refund-warning { color: #b45309; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 0.55rem 0.7rem; font-size: 0.78rem; }
    </style>
@endpush

@push('script')
    <script>
        document.getElementById('copy-share-link')?.addEventListener('click', async function () {
            const input = document.getElementById('share-link');
            try {
                await navigator.clipboard.writeText(input.value);
                this.textContent = '{{ translate('Copied') }}';
            } catch (e) {
                input.select();
                document.execCommand('copy');
            }
        });
    </script>
@endpush
