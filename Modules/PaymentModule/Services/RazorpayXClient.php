<?php

namespace Modules\PaymentModule\Services;

use Illuminate\Support\Facades\Http;
use Modules\PaymentModule\Exceptions\RazorpayXException;

final class RazorpayXClient
{
    public function __construct(
        private readonly RazorpayCheckoutCompletionService $razorpay,
        private $requester = null,
    ) {}

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $body = [], array $headers = []): array
    {
        if (is_callable($this->requester)) {
            $result = ($this->requester)($method, $path, $body, $headers);
            if (! is_array($result)) {
                throw new RazorpayXException('Invalid RazorpayX response', translate('RazorpayX_request_failed'));
            }
            if (isset($result['error'])) {
                throw $this->exceptionFromPayload($result, (int) ($result['_http_status'] ?? 400));
            }

            return $result;
        }

        $api = $this->razorpay->configureApiFromGatewaySettings();
        if ($api === null) {
            throw new RazorpayXException('Razorpay is not configured', translate('Razorpay_is_not_configured'));
        }

        $key = (string) config('razor_config.api_key');
        $secret = (string) config('razor_config.api_secret');
        $url = 'https://api.razorpay.com/v1/'.ltrim($path, '/');

        $pending = Http::withBasicAuth($key, $secret)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->withHeaders($headers);

        $response = strtoupper($method) === 'GET'
            ? $pending->get($url, $body)
            : $pending->send(strtoupper($method), $url, ['json' => $body]);

        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];

        if ($response->failed() || isset($payload['error'])) {
            throw $this->exceptionFromPayload($payload, $response->status());
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function exceptionFromPayload(array $payload, int $httpStatus = 400): RazorpayXException
    {
        $description = trim((string) ($payload['error']['description'] ?? $payload['error'] ?? ''));
        $userMessage = $this->userMessageFor($description, $httpStatus);

        return new RazorpayXException(
            $description !== '' ? $description : 'RazorpayX request failed',
            $userMessage,
            $description !== '' ? $description : null,
            $httpStatus
        );
    }

    public function userMessageFor(string $description, int $httpStatus = 400): string
    {
        $text = strtolower($description);

        if ($description === '') {
            return $httpStatus === 401
                ? translate('RazorpayX_auth_failed')
                : translate('RazorpayX_request_failed');
        }

        if (str_contains($text, 'prohibited')) {
            return translate('RazorpayX_payouts_not_enabled');
        }
        if (str_contains($text, 'ip') && str_contains($text, 'not allowed')) {
            return translate('RazorpayX_ip_not_allowed');
        }
        if (str_contains($text, 'authentication failed') || $httpStatus === 401) {
            return translate('RazorpayX_auth_failed');
        }
        if (str_contains($text, 'insufficient') || str_contains($text, 'low balance') || str_contains($text, 'not enough')) {
            return translate('RazorpayX_insufficient_balance');
        }
        if (str_contains($text, 'account_number') || str_contains($text, 'account number')) {
            return translate('RazorpayX_account_number_invalid');
        }
        if (str_contains($text, 'ifsc')) {
            return translate('RazorpayX_ifsc_invalid');
        }
        if (str_contains($text, 'vpa') || str_contains($text, 'upi')) {
            return translate('RazorpayX_upi_invalid');
        }
        if (str_contains($text, 'kyc')) {
            return translate('RazorpayX_kyc_pending');
        }

        return translate('RazorpayX_error_prefix').' '.$description;
    }
}
