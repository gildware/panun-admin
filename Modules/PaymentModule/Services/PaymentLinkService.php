<?php

namespace Modules\PaymentModule\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

final class PaymentLinkService
{
    public const EXPIRY_DAYS = 7;

    public function __construct(
        private readonly PaymentLinkSettlementService $settlement,
        private readonly PaymentLinkRazorpayService $razorpayLinks
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input, string $createdBy): PaymentLink
    {
        $resolved = $this->settlement->resolveCreateInput($input);
        $payerType = $resolved['payer_type'];
        $payerId = $resolved['payer_id'];
        $amount = round((float) $resolved['amount'], 2);
        $note = trim((string) ($input['note'] ?? ''));
        $purpose = $resolved['purpose'];
        $input['context_type'] = $resolved['context_type'];
        $input['context_id'] = $resolved['context_id'];

        if ($amount < 1) {
            throw ValidationException::withMessages([
                'amount' => translate('Amount_must_be_at_least_1'),
            ]);
        }

        $payer = $this->resolvePayer($payerType, $payerId);
        $currency = $this->currencyCode();
        $shareToken = $this->uniqueShareToken();
        $expiresAt = now()->addDays(self::EXPIRY_DAYS);

        $link = DB::transaction(function () use ($payerType, $payerId, $amount, $note, $payer, $currency, $shareToken, $expiresAt, $createdBy, $input, $purpose) {
            $paymentRequest = new PaymentRequest();
            $paymentRequest->payer_id = $payer['user_id'];
            $paymentRequest->receiver_id = null;
            $paymentRequest->payment_amount = $amount;
            $paymentRequest->success_hook = 'staff_payment_link_success';
            $paymentRequest->failure_hook = 'staff_payment_link_fail';
            $paymentRequest->currency_code = $currency;
            $paymentRequest->payment_method = 'razor_pay';
            $paymentRequest->payment_platform = 'web';
            $paymentRequest->attribute = 'payment_link';
            $paymentRequest->payer_information = json_encode([
                'name' => $payer['name'],
                'email' => $payer['email'],
                'phone' => $payer['phone'],
                'address' => '',
            ]);
            $paymentRequest->receiver_information = json_encode([
                'name' => (business_config('business_name', 'business_information'))->live_values ?? 'Panun Kaergar',
                'image' => '',
            ]);
            $paymentRequest->additional_data = json_encode([
                'payment_link' => 1,
                'share_token' => $shareToken,
                'payer_type' => $payerType,
                'provider_id' => $payerType === PaymentLink::PAYER_PROVIDER ? $payerId : null,
                'customer_id' => $payerType === PaymentLink::PAYER_CUSTOMER ? $payerId : null,
                'created_by' => $createdBy,
                'note' => $note !== '' ? $note : null,
            ]);
            $paymentRequest->external_redirect_link = url('/pay/'.$shareToken.'/done');
            $paymentRequest->save();

            $paymentRequest->attribute_id = (string) $paymentRequest->id;
            $paymentRequest->save();

            $link = PaymentLink::query()->create([
                'share_token' => $shareToken,
                'payment_request_id' => $paymentRequest->id,
                'payer_type' => $payerType,
                'payer_id' => $payerId,
                'payer_name' => $payer['name'],
                'payer_phone' => $payer['phone'],
                'payer_email' => $payer['email'],
                'purpose' => $purpose,
                'amount' => $amount,
                'currency_code' => $currency,
                'note' => $note !== '' ? $note : null,
                'status' => PaymentLink::STATUS_PENDING,
                'created_by' => $createdBy,
                'expires_at' => $expiresAt,
                'context_type' => $input['context_type'] ?? null,
                'context_id' => $input['context_id'] ?? null,
            ]);

            $additional = json_decode((string) $paymentRequest->additional_data, true) ?: [];
            $additional['payment_link_id'] = $link->id;
            $paymentRequest->additional_data = json_encode($additional);
            $paymentRequest->attribute_id = $link->id;
            $paymentRequest->save();

            return $link->fresh();
        });

        $this->settlement->markLeadLinkSent($link);

        return $this->razorpayLinks->ensureHostedLink($link->fresh() ?? $link);
    }

    public function refreshStatus(PaymentLink $link): PaymentLink
    {
        if (in_array($link->status, [PaymentLink::STATUS_PENDING, PaymentLink::STATUS_EXPIRED, PaymentLink::STATUS_CANCELLED], true)) {
            $link = $this->razorpayLinks->syncFromHostedLink($link);
        }

        if ($link->status === PaymentLink::STATUS_PENDING && $link->expires_at && $link->expires_at->isPast()) {
            $link->status = PaymentLink::STATUS_EXPIRED;
            $link->save();
        }

        return $link;
    }

    public function findByShareToken(string $token): ?PaymentLink
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        $link = PaymentLink::query()->where('share_token', $token)->first();

        return $link ? $this->syncFromPaymentRequest($this->refreshStatus($link)) : null;
    }

    public function findByPaymentRequestId(string $paymentRequestId): ?PaymentLink
    {
        $link = PaymentLink::query()->where('payment_request_id', $paymentRequestId)->first();

        return $link ? $this->refreshStatus($link) : null;
    }

    public function cancel(PaymentLink $link, string $cancelledBy): PaymentLink
    {
        $link = $this->refreshStatus($link);

        if (in_array($link->status, [PaymentLink::STATUS_PAID, PaymentLink::STATUS_REFUNDED], true)) {
            throw ValidationException::withMessages([
                'status' => translate('Paid_payment_links_cannot_be_deleted'),
            ]);
        }

        if ($link->status === PaymentLink::STATUS_CANCELLED) {
            $this->razorpayLinks->cancelHostedLink($link);

            return $link;
        }

        $this->razorpayLinks->cancelHostedLink($link);

        $link->status = PaymentLink::STATUS_CANCELLED;
        $link->cancelled_at = now();
        $link->cancelled_by = $cancelledBy;
        $link->save();

        return $link;
    }

    public function syncFromPaymentRequest(PaymentLink $link): PaymentLink
    {
        if (in_array($link->status, [PaymentLink::STATUS_PAID, PaymentLink::STATUS_REFUNDED], true)) {
            return $link;
        }

        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);
        if ($paymentRequest && (int) $paymentRequest->is_paid === 1) {
            $this->markPaidFromPaymentRequest($paymentRequest);

            return $link->fresh() ?? $link;
        }

        return $link;
    }

    public function requestCanAccess(Request $request, PaymentRequest $paymentRequest): bool
    {
        if ((string) $paymentRequest->attribute !== 'payment_link') {
            return false;
        }

        $link = $this->findByPaymentRequestId((string) $paymentRequest->id);
        if (! $link || ! $link->isPending()) {
            return false;
        }

        $token = $this->requestShareToken($request);

        return $token !== null && hash_equals((string) $link->share_token, $token);
    }

    public function requestShareToken(Request $request): ?string
    {
        $token = $request->input('share_token') ?? $request->query('share_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function markPaidFromPaymentRequest(PaymentRequest $paymentRequest): void
    {
        DB::transaction(function () use ($paymentRequest) {
            $link = PaymentLink::query()
                ->where('payment_request_id', $paymentRequest->id)
                ->lockForUpdate()
                ->first();

            if (! $link) {
                throw new \RuntimeException('Payment link not found for payment request');
            }

            if (in_array($link->status, [PaymentLink::STATUS_PAID, PaymentLink::STATUS_REFUNDED], true)) {
                return;
            }

            $transactionId = trim((string) ($paymentRequest->transaction_id ?? ''));
            $ledgerId = $this->settlement->settlePaidLink($link, $transactionId);

            $link->refresh();
            $link->status = PaymentLink::STATUS_PAID;
            $link->paid_at = now();
            $link->razorpay_payment_id = $transactionId !== '' ? $transactionId : $link->razorpay_payment_id;
            $link->ledger_transaction_id = $ledgerId ?: $link->ledger_transaction_id;
            $link->save();
        });
    }

    /**
     * @return array{user_id: string, name: string, email: string, phone: string}
     */
    public function resolvePayer(string $payerType, string $payerId): array
    {
        if ($payerType === PaymentLink::PAYER_CUSTOMER) {
            $customer = User::query()->inCustomerDirectory()->where('id', $payerId)->first();
            if (! $customer) {
                throw ValidationException::withMessages([
                    'payer_id' => translate('Customer_not_found'),
                ]);
            }

            return [
                'user_id' => (string) $customer->id,
                'name' => trim(($customer->first_name ?? '').' '.($customer->last_name ?? '')) ?: translate('Customer'),
                'email' => (string) ($customer->email ?? ''),
                'phone' => (string) ($customer->phone ?? ''),
            ];
        }

        if ($payerType === PaymentLink::PAYER_PROVIDER) {
            $provider = Provider::query()->with('owner')->where('id', $payerId)->first();
            if (! $provider || ! $provider->user_id) {
                throw ValidationException::withMessages([
                    'payer_id' => translate('Provider_not_found'),
                ]);
            }

            $owner = $provider->owner;
            $name = trim((string) ($provider->company_name ?? ''));
            if ($name === '') {
                $name = trim((string) ($provider->contact_person_name ?? ''));
            }

            return [
                'user_id' => (string) $provider->user_id,
                'name' => $name !== '' ? $name : translate('Provider'),
                'email' => (string) ($owner->email ?? $provider->company_email ?? ''),
                'phone' => (string) ($provider->contact_person_phone ?? $provider->company_phone ?? $owner->phone ?? ''),
            ];
        }

        throw ValidationException::withMessages([
            'payer_type' => translate('Select_a_customer_or_provider'),
        ]);
    }

    private function uniqueShareToken(): string
    {
        do {
            $token = Str::lower(Str::random(48));
        } while (PaymentLink::query()->where('share_token', $token)->exists());

        return $token;
    }

    private function currencyCode(): string
    {
        if (function_exists('currency_code')) {
            $code = strtoupper((string) currency_code());
            if ($code !== '') {
                return $code;
            }
        }

        return 'INR';
    }
}
