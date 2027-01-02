<?php

namespace Modules\PaymentModule\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\BookingModule\Entities\Booking;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\PaymentModule\Entities\RazorpayRefund;
use Modules\TransactionModule\Entities\LedgerTransaction;

final class RazorpayRefundService
{
    public function __construct(
        private readonly RazorpayCheckoutCompletionService $razorpay,
        private readonly RazorpayReceivedPaymentService $receivedPayments,
        private $paymentFetcher = null,
        private $refundIssuer = null,
    ) {}

    /**
     * @return array{refund: RazorpayRefund, payment: array<string, mixed>}
     */
    public function issue(string $paymentId, float $amount, string $note = '', string $speed = 'normal', ?string $adminId = null, ?string $bookingId = null): array
    {
        $paymentId = trim($paymentId);
        $amount = round($amount, 2);
        $speed = $speed === 'optimum' ? 'optimum' : 'normal';
        $note = trim($note);

        if (preg_match('/^pay_[A-Za-z0-9_]+$/', $paymentId) !== 1) {
            throw ValidationException::withMessages([
                'payment_id' => translate('Razorpay_payment_id_invalid'),
            ]);
        }

        if ($amount < 0.01) {
            throw ValidationException::withMessages([
                'amount' => translate('Refund_amount_must_be_greater_than_zero'),
            ]);
        }

        $payment = $this->fetchPayment($paymentId);
        $normalized = $this->receivedPayments->normalizePayment($payment);
        $status = (string) ($normalized['status'] ?? '');
        $captured = (bool) ($normalized['captured'] ?? false) || $status === 'captured';

        if (! $captured || in_array($status, ['failed', 'authorized', 'created'], true)) {
            throw ValidationException::withMessages([
                'payment_id' => translate('Razorpay_refund_requires_captured_payment'),
            ]);
        }

        $refundable = round((float) ($normalized['refundable_amount'] ?? 0), 2);
        if ($refundable < 0.01) {
            throw ValidationException::withMessages([
                'amount' => translate('This_payment_has_already_been_fully_refunded'),
            ]);
        }
        if ($amount - $refundable > 0.009) {
            throw ValidationException::withMessages([
                'amount' => translate('Refund_amount_cannot_exceed_remaining_refundable').': '.$refundable,
            ]);
        }

        $payload = [
            'amount' => (int) round($amount * 100),
            'speed' => $speed,
            'receipt' => substr('rfnd_'.$paymentId.'_'.now()->format('His'), 0, 40),
            'notes' => array_filter([
                'reason' => $note !== '' ? mb_substr($note, 0, 250) : 'Admin refund',
                'source' => filled($bookingId) ? 'admin_booking' : 'admin_payments',
            ]),
        ];

        try {
            $refundEntity = $this->createRefund($paymentId, $payload);
        } catch (\Throwable $e) {
            Log::warning('Razorpay refund failed', [
                'payment_id' => $paymentId,
                'amount' => $amount,
                'message' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'refund' => $e->getMessage() !== '' ? $e->getMessage() : translate('Razorpay_refund_failed'),
            ]);
        }

        $refundArray = $this->entityToArray($refundEntity);
        $refundId = trim((string) ($refundArray['id'] ?? ''));
        $refundStatus = strtolower((string) ($refundArray['status'] ?? RazorpayRefund::STATUS_PENDING));
        if (! in_array($refundStatus, [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED, RazorpayRefund::STATUS_FAILED], true)) {
            $refundStatus = RazorpayRefund::STATUS_PENDING;
        }

        $link = $this->findPaymentLink($paymentId, (string) ($normalized['order_id'] ?? ''));
        $bookingId = filled($bookingId) ? (string) $bookingId : $this->resolveBookingId($normalized, $link);

        $refund = DB::transaction(function () use ($paymentId, $normalized, $amount, $speed, $note, $adminId, $refundId, $refundStatus, $refundArray, $link, $bookingId) {
            $row = RazorpayRefund::query()->create([
                'razorpay_payment_id' => $paymentId,
                'razorpay_refund_id' => $refundId !== '' ? $refundId : null,
                'razorpay_order_id' => $normalized['order_id'] ?: null,
                'amount' => $amount,
                'currency_code' => $normalized['currency'] ?: 'INR',
                'status' => $refundStatus,
                'speed' => $speed,
                'note' => $note !== '' ? $note : null,
                'payment_link_id' => $link?->id,
                'booking_id' => $bookingId,
                'created_by' => $adminId,
                'payload' => $refundArray,
            ]);

            if ($link && ! filled($link->razorpay_payment_id)) {
                $link->razorpay_payment_id = $paymentId;
                $link->save();
            }
            $this->refreshPaymentLinkRefundTotals($link, $refundId);
            $this->recordCanceledBookingRefund($row, $bookingId, $amount, $note);

            return $row;
        });

        $this->receivedPayments->forgetCache();

        return [
            'refund' => $refund->fresh() ?? $refund,
            'payment' => $normalized,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, payment_request_id: string|null, error: string|null}
     */
    public function handleWebhook(array $payload): array
    {
        $event = (string) ($payload['event'] ?? '');
        $entity = $payload['payload']['refund']['entity'] ?? null;
        if (! is_array($entity)) {
            return [
                'status' => 'invalid_payload',
                'payment_request_id' => null,
                'error' => 'Missing refund entity',
            ];
        }

        $refundId = trim((string) ($entity['id'] ?? ''));
        $paymentId = trim((string) ($entity['payment_id'] ?? ''));
        if ($refundId === '' || $paymentId === '') {
            return [
                'status' => 'invalid_payload',
                'payment_request_id' => null,
                'error' => 'Missing Razorpay refund or payment id',
            ];
        }

        $status = strtolower((string) ($entity['status'] ?? ''));
        if ($event === 'refund.failed') {
            $status = RazorpayRefund::STATUS_FAILED;
        } elseif ($event === 'refund.processed') {
            $status = RazorpayRefund::STATUS_PROCESSED;
        } elseif (! in_array($status, [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED, RazorpayRefund::STATUS_FAILED], true)) {
            $status = RazorpayRefund::STATUS_PENDING;
        }

        $amount = isset($entity['amount']) ? round(((int) $entity['amount']) / 100, 2) : 0.0;

        if (Schema::hasTable('razorpay_refunds')) {
            $row = RazorpayRefund::query()->where('razorpay_refund_id', $refundId)->first();
            if ($row) {
                $row->status = $status;
                $row->payload = $entity;
                $row->save();
            } else {
                $link = $this->findPaymentLink($paymentId, '');
                RazorpayRefund::query()->create([
                    'razorpay_payment_id' => $paymentId,
                    'razorpay_refund_id' => $refundId,
                    'amount' => $amount > 0 ? $amount : 0,
                    'currency_code' => strtoupper((string) ($entity['currency'] ?? 'INR')),
                    'status' => $status,
                    'speed' => (string) ($entity['speed_processed'] ?? $entity['speed_requested'] ?? 'normal'),
                    'note' => 'Synced from Razorpay webhook',
                    'payment_link_id' => $link?->id,
                    'payload' => $entity,
                ]);
            }

            $link = $this->findPaymentLink($paymentId, '');
            $this->refreshPaymentLinkRefundTotals($link, $refundId);
        }

        $this->receivedPayments->forgetCache();

        return [
            'status' => 'refund_'.$status,
            'payment_request_id' => null,
            'error' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchPayment(string $paymentId): array
    {
        if (is_callable($this->paymentFetcher)) {
            $payment = ($this->paymentFetcher)($paymentId);

            return is_array($payment) ? $payment : [];
        }

        $api = $this->api();

        return $this->entityToArray($api->payment->fetch($paymentId));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createRefund(string $paymentId, array $payload): mixed
    {
        if (is_callable($this->refundIssuer)) {
            return ($this->refundIssuer)($paymentId, $payload);
        }

        $api = $this->api();

        return $api->payment->fetch($paymentId)->refund($payload);
    }

    private function api(): \Razorpay\Api\Api
    {
        $api = $this->razorpay->configureApiFromGatewaySettings();
        if (! $api) {
            throw ValidationException::withMessages([
                'refund' => translate('Razorpay_is_not_configured'),
            ]);
        }

        return $api;
    }

    private function findPaymentLink(string $paymentId, string $orderId): ?PaymentLink
    {
        if (! Schema::hasTable('payment_links')) {
            return null;
        }

        $link = PaymentLink::query()->where('razorpay_payment_id', $paymentId)->first();
        if ($link) {
            return $link;
        }

        if ($orderId !== '') {
            $link = PaymentLink::query()->where('razorpay_order_id', $orderId)->first();
            if ($link) {
                return $link;
            }
        }

        if (! Schema::hasTable('payment_requests')) {
            return null;
        }

        $paymentRequest = PaymentRequest::query()->where('transaction_id', $paymentId)->first();
        if (! $paymentRequest) {
            return null;
        }

        return PaymentLink::query()->where('payment_request_id', $paymentRequest->id)->first();
    }

    /**
     * @param  array<string, mixed>  $payment
     */
    private function resolveBookingId(array $payment, ?PaymentLink $link): ?string
    {
        if ($link && filled($link->applied_booking_id)) {
            return (string) $link->applied_booking_id;
        }
        if ($link && $link->purpose === PaymentLink::PURPOSE_BOOKING && filled($link->context_id)) {
            return (string) $link->context_id;
        }
        if (! Schema::hasTable('bookings') || ! Schema::hasColumn('bookings', 'transaction_id')) {
            return null;
        }

        $booking = Booking::query()->where('transaction_id', $payment['payment_id'] ?? '')->first();

        return $booking?->id;
    }

    private function refreshPaymentLinkRefundTotals(?PaymentLink $link, string $refundId = ''): void
    {
        if (! $link || ! Schema::hasTable('razorpay_refunds') || ! Schema::hasColumn('payment_links', 'refunded_amount')) {
            return;
        }

        if (! filled($link->razorpay_payment_id) && filled($link->razorpay_order_id)) {
            $paymentId = (string) RazorpayRefund::query()
                ->where('razorpay_order_id', $link->razorpay_order_id)
                ->whereNotNull('razorpay_payment_id')
                ->value('razorpay_payment_id');
            if ($paymentId !== '') {
                $link->razorpay_payment_id = $paymentId;
            }
        }

        $paymentId = (string) ($link->razorpay_payment_id ?: '');
        $refunded = round((float) RazorpayRefund::query()
            ->where(function ($query) use ($link, $paymentId) {
                if ($paymentId !== '') {
                    $query->where('razorpay_payment_id', $paymentId);
                }
                $query->orWhere('payment_link_id', $link->id);
            })
            ->whereIn('status', [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED])
            ->sum('amount'), 2);

        $link->refunded_amount = $refunded;
        if ($refundId !== '' && Schema::hasColumn('payment_links', 'razorpay_refund_id')) {
            $link->razorpay_refund_id = $refundId;
        }
        if ($refunded + 0.009 >= round((float) $link->amount, 2) && $refunded > 0) {
            $link->status = PaymentLink::STATUS_REFUNDED;
        } elseif ($link->status === PaymentLink::STATUS_REFUNDED && $refunded + 0.009 < round((float) $link->amount, 2)) {
            $link->status = PaymentLink::STATUS_PAID;
        }
        $link->save();
    }

    private function recordCanceledBookingRefund(RazorpayRefund $refund, ?string $bookingId, float $amount, string $note): void
    {
        if (! $bookingId || ! Schema::hasTable('bookings') || ! function_exists('ledger_record_out')) {
            return;
        }

        $booking = Booking::query()->find($bookingId);
        if (! $booking || ! in_array((string) $booking->booking_status, ['canceled', 'cancelled', 'refunded'], true)) {
            return;
        }

        $remaining = round((float) (get_booking_refund_display_totals($booking)['refundable_remaining'] ?? 0), 2);
        $ledgerAmount = min($amount, $remaining);
        if ($ledgerAmount < 0.01) {
            return;
        }

        $entry = ledger_record_out([
            'amount' => $ledgerAmount,
            'transaction_id' => $refund->razorpay_refund_id ?: $refund->razorpay_payment_id,
            'booking_id' => $booking->id,
            'reason' => LedgerTransaction::REASON_REFUND,
            'date' => now()->toDateString(),
            'reference_note' => $note !== '' ? $note : 'Razorpay refund',
            'payment_method' => 'razor_pay',
        ]);

        $refund->ledger_transaction_id = $entry->id;
        $refund->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function entityToArray(mixed $entity): array
    {
        if (is_array($entity)) {
            return $entity;
        }
        if (is_object($entity) && method_exists($entity, 'toArray')) {
            return $entity->toArray();
        }

        return (array) $entity;
    }
}
