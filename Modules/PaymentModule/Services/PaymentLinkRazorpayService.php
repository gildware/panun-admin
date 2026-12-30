<?php

namespace Modules\PaymentModule\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\PaymentRequest;
use Razorpay\Api\Api;

final class PaymentLinkRazorpayService
{
    public function __construct(
        private readonly RazorpayCheckoutCompletionService $completionService
    ) {}

    public function ensureHostedLink(PaymentLink $link): PaymentLink
    {
        if (! $this->hasHostedColumns() || ! $link->isPending()) {
            return $link;
        }

        if (filled($link->razorpay_short_url) && filled($link->razorpay_payment_link_id)) {
            return $link;
        }

        $api = $this->completionService->configureApiFromGatewaySettings();
        if (! $api) {
            return $link;
        }

        try {
            if (filled($link->razorpay_payment_link_id)) {
                $hosted = $api->paymentLink->fetch((string) $link->razorpay_payment_link_id)->toArray();
            } else {
                $hosted = $api->paymentLink->create($this->createPayload($link))->toArray();
            }
        } catch (\Throwable $e) {
            Log::warning('Unable to create Razorpay payment link', [
                'payment_link_id' => $link->id,
                'message' => $e->getMessage(),
            ]);

            return $link;
        }

        $this->storeHostedLink($link, $hosted);

        return $link->fresh() ?? $link;
    }

    public function cancelHostedLink(PaymentLink $link): void
    {
        if (! $this->hasHostedColumns() || ! filled($link->razorpay_payment_link_id)) {
            return;
        }

        $api = $this->completionService->configureApiFromGatewaySettings();
        if (! $api) {
            return;
        }

        try {
            $api->paymentLink->fetch((string) $link->razorpay_payment_link_id)->cancel();
        } catch (\Throwable $e) {
            Log::warning('Unable to cancel Razorpay payment link', [
                'payment_link_id' => $link->id,
                'razorpay_payment_link_id' => $link->razorpay_payment_link_id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function completeFromCallback(PaymentLink $link, array $query): void
    {
        $paymentId = trim((string) ($query['razorpay_payment_id'] ?? ''));
        $hostedId = trim((string) ($query['razorpay_payment_link_id'] ?? ''));
        $referenceId = trim((string) ($query['razorpay_payment_link_reference_id'] ?? ''));
        $status = trim((string) ($query['razorpay_payment_link_status'] ?? ''));
        $signature = trim((string) ($query['razorpay_signature'] ?? ''));

        if ($paymentId === '' || $hostedId === '' || $signature === '') {
            return;
        }

        if (filled($link->razorpay_payment_link_id) && ! hash_equals((string) $link->razorpay_payment_link_id, $hostedId)) {
            return;
        }

        $api = $this->completionService->configureApiFromGatewaySettings();
        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);
        if (! $api || ! $paymentRequest) {
            return;
        }

        try {
            $api->utility->verifyPaymentSignature([
                'razorpay_payment_link_id' => $hostedId,
                'razorpay_payment_id' => $paymentId,
                'razorpay_payment_link_reference_id' => $referenceId,
                'razorpay_payment_link_status' => $status,
                'razorpay_signature' => $signature,
            ]);

            $payment = $api->payment->fetch($paymentId);
            if ($payment && isset($payment['status']) && in_array($payment['status'], ['captured', 'authorized'], true)) {
                $this->completionService->completeIfValid(
                    $paymentRequest,
                    $paymentId,
                    $payment->toArray(),
                    $api,
                    $payment['status'] === 'authorized'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Razorpay payment link callback could not be completed', [
                'payment_link_id' => $link->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, payment_request_id: string|null, error: string|null}|null
     */
    public function handleWebhookPayload(array $payload): ?array
    {
        $event = (string) ($payload['event'] ?? '');
        if ($event !== 'payment_link.paid') {
            return null;
        }

        $hosted = $payload['payload']['payment_link']['entity'] ?? null;
        $payment = $payload['payload']['payment']['entity'] ?? null;
        if (! is_array($hosted) || ! is_array($payment)) {
            return [
                'status' => 'invalid_payload',
                'payment_request_id' => null,
                'error' => 'Missing payment link payload',
            ];
        }

        $paymentRequest = $this->resolvePaymentRequest($hosted, $payment);
        if (! $paymentRequest) {
            return [
                'status' => RazorpayCheckoutCompletionService::STATUS_NOT_FOUND,
                'payment_request_id' => null,
                'error' => 'Payment request not found for Razorpay payment link',
            ];
        }

        $paymentId = (string) ($payment['id'] ?? '');
        if ($paymentId === '') {
            return [
                'status' => 'invalid_payload',
                'payment_request_id' => (string) $paymentRequest->id,
                'error' => 'Missing Razorpay payment id',
            ];
        }

        $link = PaymentLink::query()->where('payment_request_id', $paymentRequest->id)->first();
        if ($link) {
            $this->storeHostedLink($link, $hosted);
            if (! empty($payment['order_id'])) {
                $link->razorpay_order_id = (string) $payment['order_id'];
                $link->save();
            }
        }

        $api = $this->completionService->configureApiFromGatewaySettings();
        $result = $this->completionService->completeIfValid(
            $paymentRequest,
            $paymentId,
            $payment,
            $api,
            false
        );

        return [
            'status' => $result,
            'payment_request_id' => (string) $paymentRequest->id,
            'error' => null,
        ];
    }

    public function resolvePaymentRequestFromNotes(array $notes): ?PaymentRequest
    {
        $paymentRequestId = trim((string) ($notes['payment_request_id'] ?? ''));
        if ($paymentRequestId !== '') {
            $resolved = $this->completionService->resolvePaymentRequestById($paymentRequestId);
            if ($resolved) {
                return $resolved;
            }
        }

        $paymentLinkId = trim((string) ($notes['payment_link_id'] ?? ''));
        if ($paymentLinkId !== '' && Schema::hasTable('payment_links')) {
            $link = PaymentLink::query()->find($paymentLinkId);
            if ($link) {
                return PaymentRequest::query()->find($link->payment_request_id);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $hosted
     * @param  array<string, mixed>  $payment
     */
    private function resolvePaymentRequest(array $hosted, array $payment): ?PaymentRequest
    {
        $notes = [];
        if (is_array($hosted['notes'] ?? null)) {
            $notes = $hosted['notes'];
        } elseif (is_array($payment['notes'] ?? null)) {
            $notes = $payment['notes'];
        }

        $resolved = $this->resolvePaymentRequestFromNotes($notes);
        if ($resolved) {
            return $resolved;
        }

        $hostedId = trim((string) ($hosted['id'] ?? ''));
        if ($hostedId !== '' && $this->hasHostedColumns()) {
            $link = PaymentLink::query()->where('razorpay_payment_link_id', $hostedId)->first();
            if ($link) {
                return PaymentRequest::query()->find($link->payment_request_id);
            }
        }

        return $this->completionService->resolvePaymentRequestFromWebhook(
            $payment,
            $this->completionService->configureApiFromGatewaySettings()
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function createPayload(PaymentLink $link): array
    {
        $customer = array_filter([
            'name' => trim((string) $link->payer_name) ?: null,
            'email' => $this->validEmail((string) $link->payer_email),
            'contact' => $this->contact((string) $link->payer_phone),
        ]);

        $payload = [
            'amount' => (int) round((float) $link->amount * 100),
            'currency' => strtoupper((string) ($link->currency_code ?: 'INR')),
            'accept_partial' => false,
            'description' => $this->description($link),
            'reference_id' => (string) $link->id,
            'notify' => ['sms' => false, 'email' => false],
            'reminder_enable' => false,
            'notes' => [
                'payment_request_id' => (string) $link->payment_request_id,
                'payment_link_id' => (string) $link->id,
                'share_token' => (string) $link->share_token,
                'purpose' => (string) $link->purpose,
            ],
        ];

        if ($customer !== []) {
            $payload['customer'] = $customer;
        }

        if ($link->expires_at) {
            $payload['expire_by'] = max(time() + 900, $link->expires_at->getTimestamp());
        }

        $callback = $this->callbackUrl($link);
        if ($callback !== null) {
            $payload['callback_url'] = $callback;
            $payload['callback_method'] = 'get';
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $hosted
     */
    private function storeHostedLink(PaymentLink $link, array $hosted): void
    {
        if (! $this->hasHostedColumns()) {
            return;
        }

        $hostedId = trim((string) ($hosted['id'] ?? ''));
        $shortUrl = trim((string) ($hosted['short_url'] ?? ''));
        $orderId = trim((string) ($hosted['order_id'] ?? ''));

        if ($hostedId !== '') {
            $link->razorpay_payment_link_id = $hostedId;
        }
        if ($shortUrl !== '') {
            $link->razorpay_short_url = $shortUrl;
        }
        if ($orderId !== '') {
            $link->razorpay_order_id = $orderId;
        }
        $link->save();
    }

    private function description(PaymentLink $link): string
    {
        $note = trim((string) $link->note);
        if ($note !== '') {
            return mb_substr($note, 0, 2048);
        }

        return mb_substr($link->purposeLabel().' · '.$link->payer_name, 0, 2048);
    }

    private function callbackUrl(PaymentLink $link): ?string
    {
        $url = url('/pay/'.$link->share_token.'/done');
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '' || in_array($host, ['localhost', '127.0.0.1'], true)) {
            return null;
        }

        return $url;
    }

    private function validEmail(string $email): ?string
    {
        $email = trim($email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function contact(string $phone): ?string
    {
        $phone = trim($phone);

        return $phone !== '' ? $phone : null;
    }

    private function hasHostedColumns(): bool
    {
        return Schema::hasTable('payment_links')
            && Schema::hasColumn('payment_links', 'razorpay_payment_link_id')
            && Schema::hasColumn('payment_links', 'razorpay_short_url');
    }
}
