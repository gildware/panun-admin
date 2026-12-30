<?php

namespace Modules\PaymentModule\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Config;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\PaymentModule\Services\PaymentLinkRazorpayService;
use Modules\PaymentModule\Services\PaymentLinkService;
use Modules\PaymentModule\Services\RazorpayCheckoutCompletionService;
use Modules\PaymentModule\Traits\Processor;
use Razorpay\Api\Api;

class PaymentLinkPayController extends Controller
{
    use Processor;

    public function __construct(
        private readonly PaymentLinkService $paymentLinks,
        private readonly PaymentLinkRazorpayService $razorpayLinks,
        private readonly RazorpayCheckoutCompletionService $completionService
    ) {
        $this->configureRazorpay();
    }

    public function show(string $token): View|RedirectResponse
    {
        $link = $this->paymentLinks->findByShareToken($token);
        if (! $link) {
            abort(404);
        }

        if ($link->isPending()) {
            $link = $this->razorpayLinks->ensureHostedLink($link);
            if (filled($link->razorpay_short_url)) {
                return redirect()->away((string) $link->razorpay_short_url);
            }
        }

        return view('paymentmodule::payment-link-pay', $this->pageData($link));
    }

    public function done(Request $request, string $token): View
    {
        $link = $this->paymentLinks->findByShareToken($token);
        if (! $link) {
            abort(404);
        }

        $this->razorpayLinks->completeFromCallback($link, $request->query());
        $link = $this->paymentLinks->findByShareToken($token) ?? $link;

        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);
        if ($paymentRequest && (int) $paymentRequest->is_paid === 1) {
            $link = $this->paymentLinks->refreshStatus($link->fresh());
        }

        return view('paymentmodule::payment-link-pay', $this->pageData($link->fresh()));
    }

    public function createOrder(Request $request, string $token): JsonResponse
    {
        $link = $this->paymentLinks->findByShareToken($token);
        if (! $link) {
            return response()->json([
                'status' => false,
                'message' => translate('This_payment_link_is_no_longer_payable'),
            ], 404);
        }

        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);

        if (! $link->isPending() || ! $paymentRequest || (int) $paymentRequest->is_paid === 1) {
            return response()->json([
                'status' => false,
                'message' => translate('This_payment_link_is_no_longer_payable'),
            ], 422);
        }

        try {
            $api = $this->api();
            $order = $api->order->create($this->completionService->buildOrderCreatePayload($paymentRequest));
            $link->razorpay_order_id = (string) ($order['id'] ?? '');
            $link->save();

            return response()->json([
                'status' => true,
                'order_id' => $order['id'],
                'amount' => $order['amount'],
                'currency' => $order['currency'],
                'key' => config('razor_config.api_key'),
                'name' => $this->businessName(),
                'description' => $link->note ?: translate('Payment'),
                'prefill' => [
                    'name' => $link->payer_name,
                    'email' => $link->payer_email,
                    'contact' => $link->payer_phone,
                ],
            ]);
        } catch (\Throwable $e) {
            $message = (string) $e->getMessage();
            if ($message === '' || stripos($message, 'Authentication failed') !== false) {
                $message = translate('Razorpay_is_not_configured');
            }

            return response()->json([
                'status' => false,
                'message' => $message,
            ], 500);
        }
    }

    public function verify(Request $request, string $token): RedirectResponse
    {
        $link = $this->paymentLinks->findByShareToken($token);
        if (! $link) {
            abort(404);
        }

        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);
        if (! $paymentRequest) {
            return redirect()->route('payment-link.pay', $token);
        }

        if ((int) $paymentRequest->is_paid === 1 || $link->isPaid()) {
            return redirect()->route('payment-link.done', $token);
        }

        if (! $link->isPending()) {
            return redirect()->route('payment-link.pay', $token);
        }

        try {
            $api = $this->api();
            $api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $request->input('order_id'),
                'razorpay_payment_id' => $request->input('payment_id'),
                'razorpay_signature' => $request->input('signature'),
            ]);

            $payment = $api->payment->fetch($request->input('payment_id'));
            if ($payment && isset($payment['status']) && in_array($payment['status'], ['captured', 'authorized'], true)) {
                $this->completionService->completeIfValid(
                    $paymentRequest,
                    (string) $request->input('payment_id'),
                    $payment->toArray(),
                    $api,
                    $payment['status'] === 'authorized'
                );
            }
        } catch (\Throwable $e) {
            // Webhook can still complete the payment if checkout closed after UPI.
        }

        return redirect()->route('payment-link.done', $token);
    }

    /**
     * @return array<string, mixed>
     */
    private function pageData(PaymentLink $link): array
    {
        return [
            'link' => $link,
            'businessName' => $this->businessName(),
            'businessLogo' => function_exists('getBusinessSettingsImageFullPath')
                ? getBusinessSettingsImageFullPath(key: 'business_logo', settingType: 'business_information', path: 'business/', defaultPath: 'assets/admin-module/img/placeholder.png')
                : '',
            'canPay' => $link->isPending(),
        ];
    }

    private function configureRazorpay(): void
    {
        $config = $this->payment_config('razor_pay', 'payment_config');
        $razor = false;
        if (! is_null($config) && $config->mode == 'live') {
            $razor = json_decode($config->live_values);
        } elseif (! is_null($config) && $config->mode == 'test') {
            $razor = json_decode($config->test_values);
        }

        if ($razor) {
            Config::set('razor_config', [
                'api_key' => $razor->api_key,
                'api_secret' => $razor->api_secret,
                'webhook_secret' => $razor->webhook_secret ?? env('RAZORPAY_WEBHOOK_SECRET'),
            ]);
        }
    }

    private function api(): Api
    {
        $key = (string) config('razor_config.api_key');
        $secret = (string) config('razor_config.api_secret');
        if ($key === '' || $secret === '') {
            throw new \RuntimeException(translate('Razorpay_is_not_configured'));
        }

        return new Api($key, $secret);
    }

    private function businessName(): string
    {
        return (string) ((business_config('business_name', 'business_information'))->live_values ?? 'Panun Kaergar');
    }
}
