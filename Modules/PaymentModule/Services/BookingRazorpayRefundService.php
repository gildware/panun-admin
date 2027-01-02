<?php

namespace Modules\PaymentModule\Services;

use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingPartialPayment;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\PaymentModule\Entities\RazorpayRefund;
use Modules\TransactionModule\Entities\LedgerTransaction;

final class BookingRazorpayRefundService
{
    public function __construct(
        private readonly RazorpayRefundService $refunds,
    ) {}

    /**
     * @return list<array{payment_id: string, amount: float, amount_refunded: float, refundable_amount: float}>
     */
    public function paymentsForBooking(Booking $booking): array
    {
        $candidates = $this->collectPaymentCandidates($booking);
        if ($candidates === []) {
            return [];
        }

        $refundedByPayment = $this->refundedAmounts(array_keys($candidates));
        $bookingRemaining = round((float) (get_booking_refund_display_totals($booking)['refundable_remaining'] ?? 0), 2);
        $rows = [];

        foreach ($candidates as $paymentId => $amount) {
            $refunded = round((float) ($refundedByPayment[$paymentId] ?? 0), 2);
            $paymentRefundable = $amount > 0.009
                ? round(max(0, $amount - $refunded), 2)
                : $bookingRemaining;
            $refundable = round(min($paymentRefundable, max(0, $bookingRemaining)), 2);
            if ($refundable < 0.01) {
                continue;
            }

            $rows[] = [
                'payment_id' => $paymentId,
                'amount' => round(max($amount, $refunded + $refundable), 2),
                'amount_refunded' => $refunded,
                'refundable_amount' => $refundable,
            ];
        }

        return $rows;
    }

    /**
     * @return array{refund: RazorpayRefund, payment: array<string, mixed>}
     */
    public function issueForBooking(
        Booking $booking,
        string $paymentId,
        float $amount,
        string $note = '',
        string $speed = 'normal',
        ?string $adminId = null
    ): array {
        $paymentId = trim($paymentId);
        $amount = round($amount, 2);
        $payments = collect($this->paymentsForBooking($booking))->keyBy('payment_id');
        $payment = $payments->get($paymentId);

        if (! is_array($payment)) {
            throw ValidationException::withMessages([
                'payment_id' => translate('No_razorpay_payment_found_for_booking'),
            ]);
        }

        $bookingRemaining = round((float) (get_booking_refund_display_totals($booking)['refundable_remaining'] ?? 0), 2);
        $maxAmount = round(min((float) $payment['refundable_amount'], $bookingRemaining), 2);
        if ($amount - $maxAmount > 0.009) {
            throw ValidationException::withMessages([
                'amount' => translate('Refund_amount_cannot_exceed_remaining_refundable').': '.$maxAmount,
            ]);
        }

        return $this->refunds->issue(
            $paymentId,
            $amount,
            $note,
            $speed,
            $adminId,
            (string) $booking->id
        );
    }

    /**
     * @return array<string, float>
     */
    private function collectPaymentCandidates(Booking $booking): array
    {
        $candidates = [];
        $this->rememberPayment($candidates, (string) ($booking->transaction_id ?? ''), 0);

        if (Schema::hasTable('booking_partial_payments')) {
            $booking->loadMissing('booking_partial_payments');
            foreach ($booking->booking_partial_payments as $partial) {
                if (! $partial instanceof BookingPartialPayment) {
                    continue;
                }
                $txn = function_exists('booking_partial_payment_resolve_transaction_id')
                    ? (string) (booking_partial_payment_resolve_transaction_id($partial, $booking) ?? '')
                    : (string) ($partial->transaction_id ?? '');
                $this->rememberPayment($candidates, $txn, (float) ($partial->paid_amount ?? 0));
            }
        }

        if (Schema::hasTable('ledger_transactions')) {
            $ledgerRows = LedgerTransaction::query()
                ->where('booking_id', $booking->id)
                ->where('type', LedgerTransaction::TYPE_IN)
                ->get(['transaction_id', 'amount']);
            foreach ($ledgerRows as $row) {
                $this->rememberPayment($candidates, (string) ($row->transaction_id ?? ''), (float) ($row->amount ?? 0));
            }
        }

        if (Schema::hasTable('payment_links')) {
            $links = PaymentLink::query()
                ->where(function ($query) use ($booking) {
                    $query->where('applied_booking_id', $booking->id)
                        ->orWhere(function ($inner) use ($booking) {
                            $inner->where('purpose', PaymentLink::PURPOSE_BOOKING)
                                ->where('context_id', $booking->id);
                        });
                })
                ->whereIn('status', [PaymentLink::STATUS_PAID, PaymentLink::STATUS_REFUNDED])
                ->get(['razorpay_payment_id', 'amount', 'payment_request_id']);
            foreach ($links as $link) {
                $this->rememberPayment($candidates, (string) ($link->razorpay_payment_id ?? ''), (float) ($link->amount ?? 0));
            }
        }

        if (Schema::hasTable('payment_requests')) {
            $requests = PaymentRequest::query()
                ->where('is_paid', 1)
                ->where(function ($query) use ($booking) {
                    $query->where(function ($inner) use ($booking) {
                        $inner->where('attribute', 'booking')
                            ->whereIn('attribute_id', array_filter([(string) $booking->id, (string) ($booking->readable_id ?? '')]));
                    });
                    if (filled($booking->id)) {
                        $query->orWhere('additional_data', 'like', '%'.$booking->id.'%');
                    }
                    if (filled($booking->readable_id)) {
                        $query->orWhere('additional_data', 'like', '%'.$booking->readable_id.'%');
                    }
                })
                ->get(['transaction_id', 'payment_amount', 'payment_method']);
            foreach ($requests as $request) {
                $method = strtolower(trim((string) ($request->payment_method ?? '')));
                if ($method !== '' && ! in_array($method, ['razor_pay', 'razorpay'], true)) {
                    continue;
                }
                $this->rememberPayment($candidates, (string) ($request->transaction_id ?? ''), (float) ($request->payment_amount ?? 0));
            }
        }

        return $candidates;
    }

    /**
     * @param  array<string, float>  $candidates
     */
    private function rememberPayment(array &$candidates, string $paymentId, float $amount): void
    {
        $paymentId = trim($paymentId);
        if (preg_match('/^pay_[A-Za-z0-9_]+$/', $paymentId) !== 1) {
            return;
        }

        $amount = round(max(0, $amount), 2);
        $candidates[$paymentId] = max($candidates[$paymentId] ?? 0, $amount);
    }

    /**
     * @param  list<string>  $paymentIds
     * @return array<string, float>
     */
    private function refundedAmounts(array $paymentIds): array
    {
        if ($paymentIds === [] || ! Schema::hasTable('razorpay_refunds')) {
            return [];
        }

        return RazorpayRefund::query()
            ->whereIn('razorpay_payment_id', $paymentIds)
            ->whereIn('status', [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED])
            ->selectRaw('razorpay_payment_id, SUM(amount) as refunded_total')
            ->groupBy('razorpay_payment_id')
            ->pluck('refunded_total', 'razorpay_payment_id')
            ->map(fn ($amount) => round((float) $amount, 2))
            ->all();
    }
}
