@can('payment_link_manage')
<div class="top-nav-item">
    <a href="{{ route('admin.payments.index', ['tab' => 'generate']) }}"
       class="top-nav-trigger {{ request()->is('admin/payments*') || request()->is('admin/payment-links*') ? 'active-menu' : '' }}"
       @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
        @include('adminmodule::layouts.partials.top-nav._employee-nav-icon', ['icon' => 'payments'])
        @include('adminmodule::layouts.partials.top-nav._employee-nav-label', [
            'label' => translate('Razorpay_payment'),
        ])
    </a>
</div>
@endcan
