<?php

use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\PaymentModule\Services\PaymentLinkService;

if (! function_exists('staff_payment_link_success')) {
    function staff_payment_link_success($data): void
    {
        $paymentRequest = $data instanceof PaymentRequest
            ? $data
            : PaymentRequest::query()->find($data['id'] ?? null);

        if (! $paymentRequest) {
            throw new RuntimeException('Payment link payment request was not found');
        }

        app(PaymentLinkService::class)->markPaidFromPaymentRequest($paymentRequest);
    }
}

if (! function_exists('staff_payment_link_fail')) {
    function staff_payment_link_fail($data): void
    {
        // Checkout can be retried until the link expires or is cancelled.
    }
}
