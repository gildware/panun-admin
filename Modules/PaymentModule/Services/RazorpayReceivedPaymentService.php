<?php

namespace Modules\PaymentModule\Services;

use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingPartialPayment;
use Modules\LeadManagement\Entities\Lead;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\PaymentModule\Entities\RazorpayRefund;
use Modules\PaymentModule\Entities\RazorpayWebhookLog;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

final class RazorpayReceivedPaymentService
{
    public const CACHE_KEY = 'razorpay_received_payments_v2';

    public const CACHE_VERSION_KEY = 'razorpay_received_payments_version';

    public const FETCH_LIMIT = 500;

    public const PERIODS = ['all', 'this_month', 'last_month', 'last_90', 'custom'];

    public const METHODS = ['all', 'upi', 'card', 'netbanking', 'wallet'];

    public const BALANCE_CACHE_KEY = 'razorpay_current_balance';

    public function __construct(
        private readonly RazorpayCheckoutCompletionService $razorpay,
        private $fetcher = null,
        private $balanceFetcher = null
    ) {}

    /**
     * @return array{amount: float|null, error: string|null}
     */
    public function currentBalance(): array
    {
        try {
            if (is_callable($this->balanceFetcher)) {
                $raw = ($this->balanceFetcher)();
            } else {
                $raw = Cache::remember(self::BALANCE_CACHE_KEY, 60, function () {
                    $payload = $this->api()->request->request('GET', '/balances');
                    $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
                    $first = is_array($items[0] ?? null) ? $items[0] : [];

                    return array_key_exists('balance', $first) ? (int) $first['balance'] : null;
                });
            }

            if ($raw === null || $raw === '') {
                return ['amount' => null, 'error' => translate('Razorpay_is_not_configured')];
            }

            return [
                'amount' => round(((int) $raw) / 100, 2),
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'amount' => null,
                'error' => $e->getMessage() !== '' ? $e->getMessage() : translate('Razorpay_is_not_configured'),
            ];
        }
    }

    /**
     * @param  array{search?: string, status?: string, source?: string, method?: string, period?: string, date_from?: string, date_to?: string, page?: int, per_page?: int}  $filters
     * @return array{payments: LengthAwarePaginator, summary: array<string, mixed>, fetch_error: string|null, fetched_from: string, range: array<string, mixed>}
     */
    public function list(array $filters = []): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? 'received'));
        $source = trim((string) ($filters['source'] ?? 'all'));
        $method = trim((string) ($filters['method'] ?? 'all'));
        $range = $this->resolveRange($filters);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(10, min(50, (int) ($filters['per_page'] ?? 25)));

        if (! in_array($status, ['received', 'all', 'failed', 'refunded', 'authorized'], true)) {
            $status = 'received';
        }
        if (! in_array($source, ['all', 'payment_link', 'app'], true)) {
            $source = 'all';
        }
        if (! in_array($method, self::METHODS, true)) {
            $method = 'all';
        }

        $exactPayment = preg_match('/^pay_[A-Za-z0-9_]+$/', $search) === 1;
        $fetched = $this->fetchPayments($search, $exactPayment ? null : $range['from_ts'], $exactPayment ? null : $range['to_ts']);
        $rows = $this->enrich($fetched['payments']);
        $fromTs = $exactPayment ? null : $range['from_ts'];
        $toTs = $exactPayment ? null : $range['to_ts'];
        $windowRows = $this->filter($rows, '', 'all', 'all', 'all', $fromTs, $toTs);
        $filtered = $this->filter($rows, $search, $status, $source, $method, $fromTs, $toTs);

        $paginator = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $received = $windowRows->filter(fn (array $row) => $this->isReceivedRow($row));
        $refunded = $windowRows->filter(fn (array $row) => $this->isRefundedRow($row));

        return [
            'payments' => $paginator,
            'summary' => [
                'total' => $windowRows->count(),
                'received' => $received->count(),
                'failed' => $windowRows->where('status', 'failed')->count(),
                'refunded' => $refunded->count(),
                'received_amount' => round((float) $received->sum(fn (array $row) => max(0, (float) ($row['amount'] ?? 0) - (float) ($row['amount_refunded'] ?? 0))), 2),
                'refunded_amount' => round((float) $refunded->sum(fn (array $row) => (float) ($row['amount_refunded'] ?? 0)), 2),
            ],
            'fetch_error' => $fetched['error'],
            'fetched_from' => $fetched['from'],
            'range' => $range + [
                'truncated' => (bool) ($fetched['truncated'] ?? false),
                'loaded' => $rows->count(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{period: string, date_from: string, date_to: string, from_ts: int|null, to_ts: int|null, label: string}
     */
    public function resolveRange(array $filters): array
    {
        $period = trim((string) ($filters['period'] ?? 'all'));
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if (! in_array($period, self::PERIODS, true)) {
            $period = 'all';
        }
        if ($period !== 'custom' && $period !== 'all' && ($dateFrom !== '' || $dateTo !== '')) {
            $dateFrom = '';
            $dateTo = '';
        }
        if ($period === 'all') {
            $dateFrom = '';
            $dateTo = '';
        }

        $tz = (string) config('app.timezone', 'UTC');
        $now = Carbon::now($tz);
        if ($period === 'this_month') {
            $dateFrom = $now->copy()->startOfMonth()->toDateString();
            $dateTo = $now->copy()->endOfMonth()->toDateString();
        } elseif ($period === 'last_month') {
            $last = $now->copy()->subMonthNoOverflow();
            $dateFrom = $last->copy()->startOfMonth()->toDateString();
            $dateTo = $last->copy()->endOfMonth()->toDateString();
        } elseif ($period === 'last_90') {
            $dateFrom = $now->copy()->subDays(89)->toDateString();
            $dateTo = $now->toDateString();
        } elseif ($period === 'all') {
            $dateFrom = '';
            $dateTo = '';
        }

        $fromTs = $this->dayStart($dateFrom, $tz);
        $toTs = $this->dayEnd($dateTo, $tz);
        if ($fromTs && $toTs && $fromTs > $toTs) {
            [$fromTs, $toTs] = [$toTs, $fromTs];
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $label = translate('All_dates');
        if ($dateFrom !== '' || $dateTo !== '') {
            $label = trim(($dateFrom !== '' ? Carbon::parse($dateFrom, $tz)->format('d M Y') : '…').' – '.($dateTo !== '' ? Carbon::parse($dateTo, $tz)->format('d M Y') : '…'));
        }

        return [
            'period' => $period,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'from_ts' => $fromTs,
            'to_ts' => $toTs,
            'label' => $label,
        ];
    }

    /**
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    public function normalizePayment(array $payment): array
    {
        $notes = $payment['notes'] ?? [];
        if (! is_array($notes)) {
            $notes = [];
        }

        $card = is_array($payment['card'] ?? null) ? $payment['card'] : [];
        $createdAt = isset($payment['created_at']) ? (int) $payment['created_at'] : null;
        $status = strtolower((string) ($payment['status'] ?? ''));
        if (! empty($payment['captured']) && $status === 'authorized') {
            $status = 'captured';
        }

        $amount = isset($payment['amount']) ? round(((int) $payment['amount']) / 100, 2) : 0.0;
        $amountRefunded = isset($payment['amount_refunded']) ? round(((int) $payment['amount_refunded']) / 100, 2) : 0.0;
        if ($status === 'refunded' && $amountRefunded < 0.01) {
            $amountRefunded = $amount;
        }
        $refundable = max(0.0, round($amount - $amountRefunded, 2));
        $captured = (bool) ($payment['captured'] ?? false) || in_array($status, ['captured', 'refunded'], true);

        return [
            'payment_id' => (string) ($payment['id'] ?? ''),
            'order_id' => (string) ($payment['order_id'] ?? ''),
            'amount' => $amount,
            'amount_refunded' => $amountRefunded,
            'refundable_amount' => $refundable,
            'can_refund' => $captured && in_array($status, ['captured', 'refunded'], true) && $refundable >= 0.01,
            'currency' => strtoupper((string) ($payment['currency'] ?? 'INR')),
            'status' => $status !== '' ? $status : 'unknown',
            'method' => strtolower((string) ($payment['method'] ?? '')),
            'email' => (string) ($payment['email'] ?? ''),
            'contact' => (string) ($payment['contact'] ?? ''),
            'vpa' => (string) ($payment['vpa'] ?? ''),
            'bank' => (string) ($payment['bank'] ?? ''),
            'wallet' => (string) ($payment['wallet'] ?? ''),
            'card_network' => (string) ($card['network'] ?? ''),
            'card_last4' => (string) ($card['last4'] ?? ''),
            'card_type' => (string) ($card['type'] ?? ''),
            'fee' => isset($payment['fee']) ? round(((int) $payment['fee']) / 100, 2) : null,
            'tax' => isset($payment['tax']) ? round(((int) $payment['tax']) / 100, 2) : null,
            'description' => (string) ($payment['description'] ?? ''),
            'error_code' => (string) ($payment['error_code'] ?? ''),
            'error_description' => (string) ($payment['error_description'] ?? ''),
            'error_reason' => (string) ($payment['error_reason'] ?? ''),
            'captured' => $captured,
            'international' => (bool) ($payment['international'] ?? false),
            'notes' => $notes,
            'payment_request_id' => trim((string) ($notes['payment_request_id'] ?? '')),
            'note_booking_readable_id' => trim((string) ($notes['booking_readable_id'] ?? '')),
            'note_payment_link_id' => trim((string) ($notes['payment_link_id'] ?? '')),
            'note_context_id' => trim((string) ($notes['context_id'] ?? '')),
            'note_purpose' => trim((string) ($notes['purpose'] ?? '')),
            'paid_at' => $createdAt ? Carbon::createFromTimestamp($createdAt) : null,
            'paid_at_label' => $createdAt ? Carbon::createFromTimestamp($createdAt)->format('d M Y, h:i A') : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     * @return Collection<int, array<string, mixed>>
     */
    public function enrich(array $payments): Collection
    {
        $normalized = collect($payments)
            ->map(fn ($payment) => $this->normalizePayment(is_array($payment) ? $payment : []))
            ->filter(fn (array $row) => $row['payment_id'] !== '')
            ->values();

        $paymentIds = $normalized->pluck('payment_id')->filter()->unique()->values()->all();
        $refundsByPayment = $this->refundsForPayments($paymentIds);
        $orderIds = $normalized->pluck('order_id')->filter()->unique()->values()->all();
        $requestIds = $normalized->pluck('payment_request_id')->filter()->unique()->values()->all();
        $noteLinkIds = $normalized->pluck('note_payment_link_id')->filter()->unique()->values()->all();
        $webhookRequestIds = [];

        $logsByPayment = collect();
        if (Schema::hasTable('razorpay_webhook_logs') && $paymentIds !== []) {
            $logsByPayment = RazorpayWebhookLog::query()
                ->whereIn('razorpay_payment_id', $paymentIds)
                ->get()
                ->keyBy('razorpay_payment_id');
            $webhookRequestIds = $logsByPayment->pluck('payment_request_id')->filter()->unique()->values()->all();
            $requestIds = array_values(array_unique(array_merge($requestIds, $webhookRequestIds)));
        }

        $linksByPayment = collect();
        $linksByOrder = collect();
        $linksByRequest = collect();
        $linksById = collect();
        if (Schema::hasTable('payment_links') && ($paymentIds !== [] || $orderIds !== [] || $requestIds !== [] || $noteLinkIds !== [])) {
            $links = PaymentLink::query()
                ->where(function ($query) use ($paymentIds, $orderIds, $requestIds, $noteLinkIds) {
                    if ($paymentIds !== []) {
                        $query->orWhereIn('razorpay_payment_id', $paymentIds);
                    }
                    if ($orderIds !== []) {
                        $query->orWhereIn('razorpay_order_id', $orderIds);
                    }
                    if ($requestIds !== []) {
                        $query->orWhereIn('payment_request_id', $requestIds);
                    }
                    if ($noteLinkIds !== []) {
                        $query->orWhereIn('id', $noteLinkIds);
                    }
                })
                ->get();
            $linksByPayment = $links->filter(fn (PaymentLink $link) => filled($link->razorpay_payment_id))->keyBy('razorpay_payment_id');
            $linksByOrder = $links->filter(fn (PaymentLink $link) => filled($link->razorpay_order_id))->keyBy('razorpay_order_id');
            $linksByRequest = $links->filter(fn (PaymentLink $link) => filled($link->payment_request_id))->keyBy('payment_request_id');
            $linksById = $links->keyBy('id');
        }

        $requests = collect();
        if (Schema::hasTable('payment_requests') && ($requestIds !== [] || $paymentIds !== [])) {
            $requests = PaymentRequest::query()
                ->where(function ($query) use ($requestIds, $paymentIds) {
                    if ($requestIds !== []) {
                        $query->orWhereIn('id', $requestIds);
                    }
                    if ($paymentIds !== []) {
                        $query->orWhereIn('transaction_id', $paymentIds);
                    }
                })
                ->get()
                ->keyBy('id');
        }
        $requestsByTxn = $requests->filter(fn ($request) => filled($request->transaction_id))->keyBy('transaction_id');

        $bookingIds = $linksById
            ->flatMap(fn (PaymentLink $link) => array_filter([(string) $link->applied_booking_id, $link->purpose === PaymentLink::PURPOSE_BOOKING ? (string) $link->context_id : '']))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $bookingReadableIds = $requests
            ->filter(fn ($request) => (string) $request->attribute === 'booking' && filled($request->attribute_id))
            ->pluck('attribute_id')
            ->merge($normalized->pluck('note_booking_readable_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();
        foreach ($requests as $request) {
            $additional = json_decode((string) ($request->additional_data ?? ''), true);
            if (is_array($additional) && filled($additional['booking_id'] ?? null)) {
                $bookingIds[] = (string) $additional['booking_id'];
            }
            if (is_array($additional) && filled($additional['readable_id'] ?? null)) {
                $bookingReadableIds[] = (string) $additional['readable_id'];
            }
            if ((string) $request->attribute === 'booking' && filled($request->attribute_id) && preg_match('/^[0-9a-f-]{36}$/i', (string) $request->attribute_id) === 1) {
                $bookingIds[] = (string) $request->attribute_id;
            }
            if ((string) $request->attribute === 'payment_link' && filled($request->attribute_id) && ! $linksById->has($request->attribute_id) && Schema::hasTable('payment_links')) {
                $extra = PaymentLink::query()->find($request->attribute_id);
                if ($extra) {
                    $linksById[$extra->id] = $extra;
                    if (filled($extra->payment_request_id)) {
                        $linksByRequest[$extra->payment_request_id] = $extra;
                    }
                    if ($extra->purpose === PaymentLink::PURPOSE_BOOKING && filled($extra->context_id)) {
                        $bookingIds[] = (string) $extra->context_id;
                    }
                    if (filled($extra->applied_booking_id)) {
                        $bookingIds[] = (string) $extra->applied_booking_id;
                    }
                }
            }
        }

        $partialBookingByTxn = collect();
        if (Schema::hasTable('booking_partial_payments') && $paymentIds !== [] && Schema::hasColumn('booking_partial_payments', 'transaction_id')) {
            $partials = BookingPartialPayment::query()
                ->whereIn('transaction_id', $paymentIds)
                ->get(['booking_id', 'transaction_id']);
            $partialBookingByTxn = $partials->filter(fn ($partial) => filled($partial->booking_id))->keyBy('transaction_id');
            $bookingIds = array_values(array_unique(array_merge($bookingIds, $partials->pluck('booking_id')->filter()->all())));
        }

        $bookingsByTxn = collect();
        $bookingsByReadable = collect();
        $bookingsById = collect();
        if (Schema::hasTable('bookings')) {
            if ($paymentIds !== [] && Schema::hasColumn('bookings', 'transaction_id')) {
                $bookingsByTxn = Booking::query()
                    ->whereIn('transaction_id', $paymentIds)
                    ->get(['id', 'readable_id', 'transaction_id', 'customer_id'])
                    ->keyBy('transaction_id');
                $bookingIds = array_values(array_unique(array_merge($bookingIds, $bookingsByTxn->pluck('id')->all())));
            }
            if ($bookingReadableIds !== []) {
                $bookingsByReadable = Booking::query()
                    ->whereIn('readable_id', $bookingReadableIds)
                    ->get(['id', 'readable_id', 'transaction_id', 'customer_id'])
                    ->keyBy('readable_id');
                $bookingIds = array_values(array_unique(array_merge($bookingIds, $bookingsByReadable->pluck('id')->all())));
            }
            if ($bookingIds !== []) {
                $bookingsById = Booking::query()
                    ->whereIn('id', $bookingIds)
                    ->get(['id', 'readable_id', 'transaction_id', 'customer_id'])
                    ->keyBy('id');
            }
        }

        $leadIds = $linksById
            ->filter(fn (PaymentLink $link) => $link->purpose === PaymentLink::PURPOSE_LEAD)
            ->pluck('context_id')
            ->merge($normalized->filter(fn (array $row) => ($row['note_purpose'] ?? '') === PaymentLink::PURPOSE_LEAD)->pluck('note_context_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $leadsById = collect();
        if ($leadIds !== [] && Schema::hasTable('leads')) {
            $leadsById = Lead::query()->whereIn('id', $leadIds)->get(['id', 'name'])->keyBy('id');
        }

        $providerIds = $linksById
            ->filter(fn (PaymentLink $link) => $link->purpose === PaymentLink::PURPOSE_PROVIDER)
            ->flatMap(fn (PaymentLink $link) => array_filter([(string) $link->payer_id, (string) $link->context_id]))
            ->merge($normalized->filter(fn (array $row) => ($row['note_purpose'] ?? '') === PaymentLink::PURPOSE_PROVIDER)->pluck('note_context_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $providersById = collect();
        if ($providerIds !== [] && Schema::hasTable('providers')) {
            $providersById = Provider::query()->whereIn('id', $providerIds)->get(['id', 'company_name', 'contact_person_name'])->keyBy('id');
        }

        $phones = $normalized->pluck('contact')->filter()->unique()->values()->all();
        $usersByPhone = collect();
        if ($phones !== [] && Schema::hasTable('users')) {
            $variants = [];
            foreach ($phones as $phone) {
                $variants = array_merge($variants, $this->phoneVariants((string) $phone));
            }
            foreach (User::query()->whereIn('phone', array_values(array_unique($variants)))->get(['id', 'first_name', 'last_name', 'phone']) as $user) {
                foreach ($this->phoneVariants((string) $user->phone) as $variant) {
                    $usersByPhone[$variant] = $user;
                }
            }
        }

        return $normalized->map(function (array $row) use (
            $linksByPayment,
            $linksByOrder,
            $linksByRequest,
            $linksById,
            $requests,
            $requestsByTxn,
            $logsByPayment,
            $bookingsByTxn,
            $bookingsByReadable,
            $bookingsById,
            $partialBookingByTxn,
            $leadsById,
            $providersById,
            $usersByPhone,
            $refundsByPayment
        ) {
            $paymentRequestId = (string) ($row['payment_request_id'] ?? '');
            if ($paymentRequestId === '' && $logsByPayment->has($row['payment_id'])) {
                $paymentRequestId = trim((string) $logsByPayment->get($row['payment_id'])->payment_request_id);
                $row['payment_request_id'] = $paymentRequestId;
            }

            $link = $linksByPayment->get($row['payment_id'])
                ?: $linksByOrder->get($row['order_id'])
                ?: ($paymentRequestId !== '' ? $linksByRequest->get($paymentRequestId) : null)
                ?: (($row['note_payment_link_id'] ?? '') !== '' ? $linksById->get($row['note_payment_link_id']) : null);

            $paymentRequest = $paymentRequestId !== '' ? $requests->get($paymentRequestId) : null;
            $paymentRequest = $paymentRequest ?: $requestsByTxn->get($row['payment_id']);
            if (! $link && $paymentRequest && (string) $paymentRequest->attribute === 'payment_link') {
                $link = $linksById->get((string) $paymentRequest->attribute_id) ?: $linksByRequest->get((string) $paymentRequest->id);
            }

            $booking = $bookingsByTxn->get($row['payment_id']);
            if (! $booking && $partialBookingByTxn->has($row['payment_id'])) {
                $booking = $bookingsById->get((string) $partialBookingByTxn->get($row['payment_id'])->booking_id);
            }
            if (! $booking && $paymentRequest && (string) $paymentRequest->attribute === 'booking') {
                $booking = $bookingsByReadable->get((string) $paymentRequest->attribute_id)
                    ?: $bookingsById->get((string) $paymentRequest->attribute_id);
            }
            if (! $booking && ($row['note_booking_readable_id'] ?? '') !== '') {
                $booking = $bookingsByReadable->get($row['note_booking_readable_id']);
            }
            if (! $booking && $link && filled($link->applied_booking_id)) {
                $booking = $bookingsById->get((string) $link->applied_booking_id);
            }
            if (! $booking && $link && $link->purpose === PaymentLink::PURPOSE_BOOKING && filled($link->context_id)) {
                $booking = $bookingsById->get((string) $link->context_id);
            }

            $source = 'app';
            $sourceLabel = translate('App_checkout');
            $payerName = null;

            if ($link || ($paymentRequest && (string) $paymentRequest->attribute === 'payment_link')) {
                $source = 'payment_link';
                $sourceLabel = $link ? $link->purposeLabel() : translate('Payment_link');
                if ($link) {
                    $payerName = $link->payer_name;
                }
            } elseif ($paymentRequest) {
                $attribute = (string) $paymentRequest->attribute;
                $sourceLabel = $attribute !== '' ? translate('App_checkout').' · '.$attribute : translate('App_checkout');
                $payer = json_decode((string) $paymentRequest->payer_information, true);
                $payerName = is_array($payer) ? trim((string) ($payer['name'] ?? '')) : null;
            }

            $record = $this->linkedRecord($row, $link, $paymentRequest, $booking, $leadsById, $providersById, $bookingsById);

            if (! $payerName && $row['contact'] !== '') {
                foreach ($this->phoneVariants((string) $row['contact']) as $variant) {
                    $user = $usersByPhone->get($variant);
                    if ($user) {
                        $payerName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                        break;
                    }
                }
            }

            $row['source'] = $source;
            $row['source_label'] = $sourceLabel;
            $row['record_label'] = $record['label'];
            $row['record_url'] = $record['url'];
            $row['payer_name'] = $payerName ?: ($row['email'] !== '' && $row['email'] !== 'void@razorpay.com' ? $row['email'] : ($row['contact'] ?: '—'));
            $row['instrument'] = $this->instrumentLabel($row);
            $row['payment_request_found'] = $paymentRequest !== null;
            $row['local_paid'] = $paymentRequest ? (int) $paymentRequest->is_paid === 1 : ($link?->isPaid() ?? false);
            $row['payment_link_id'] = $link?->id;
            $row['booking_id'] = $booking?->id;
            $row = $this->applyRefundState($row, $refundsByPayment);

            return $row;
        })->values();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function applyRefundState(array $row, ?Collection $refunds = null): array
    {
        $paymentId = (string) ($row['payment_id'] ?? '');
        $refunds ??= $this->refundsForPayments($paymentId !== '' ? [$paymentId] : []);
        $paymentRefunds = collect($refunds->get($paymentId, collect()));
        $localRefunded = round((float) $paymentRefunds
            ->whereIn('status', [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED])
            ->sum('amount'), 2);
        $amount = round((float) ($row['amount'] ?? 0), 2);
        $amountRefunded = max(round((float) ($row['amount_refunded'] ?? 0), 2), $localRefunded);
        if (($row['status'] ?? '') === 'refunded' && $amountRefunded < 0.01) {
            $amountRefunded = $amount;
        }
        $refundable = max(0.0, round($amount - $amountRefunded, 2));
        $latest = $paymentRefunds->sortByDesc('created_at')->first();
        $refundStatus = is_array($latest) ? (string) ($latest['status'] ?? '') : (string) ($latest->status ?? '');
        if ($refundStatus === '' && $amountRefunded >= 0.01) {
            $refundStatus = RazorpayRefund::STATUS_PROCESSED;
        }

        $row['amount_refunded'] = $amountRefunded;
        $row['refundable_amount'] = $refundable;
        $row['refund_status'] = $refundStatus;
        $row['refund_id'] = is_array($latest)
            ? (string) ($latest['razorpay_refund_id'] ?? '')
            : (string) ($latest->razorpay_refund_id ?? '');
        $row['refund_status_label'] = $this->refundStatusLabel($refundStatus, $amountRefunded, $refundable);
        $row['can_refund'] = ! empty($row['captured'])
            && in_array(($row['status'] ?? ''), ['captured', 'refunded'], true)
            && $refundable >= 0.01
            && $refundStatus !== RazorpayRefund::STATUS_PENDING;

        if ($refundStatus === RazorpayRefund::STATUS_PENDING) {
            $row['display_status'] = 'refund_pending';
        } elseif ($amountRefunded >= 0.01 && $refundable < 0.01) {
            $row['display_status'] = 'refunded';
            $row['status'] = ($row['status'] ?? '') === 'captured' ? 'refunded' : ($row['status'] ?? 'refunded');
        } elseif ($amountRefunded >= 0.01) {
            $row['display_status'] = 'partial_refund';
        } else {
            $row['display_status'] = (string) ($row['status'] ?? '');
        }

        return $row;
    }

    /**
     * @param  list<string>  $paymentIds
     * @return Collection<string, Collection<int, RazorpayRefund>>
     */
    public function refundsForPayments(array $paymentIds): Collection
    {
        if ($paymentIds === [] || ! Schema::hasTable('razorpay_refunds')) {
            return collect();
        }

        return RazorpayRefund::query()
            ->whereIn('razorpay_payment_id', $paymentIds)
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('razorpay_payment_id');
    }

    public function refundStatusLabel(string $refundStatus, float $amountRefunded = 0, float $refundable = 0): string
    {
        return match ($refundStatus) {
            RazorpayRefund::STATUS_PENDING => translate('Refund_pending'),
            RazorpayRefund::STATUS_FAILED => translate('Refund_failed'),
            RazorpayRefund::STATUS_PROCESSED => $refundable >= 0.01 && $amountRefunded >= 0.01
                ? translate('Partially_refunded')
                : translate('Refund_processed'),
            default => $amountRefunded >= 0.01
                ? ($refundable >= 0.01 ? translate('Partially_refunded') : translate('Refunded'))
                : '',
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function isReceivedRow(array $row): bool
    {
        return ($row['status'] ?? '') === 'captured' && (float) ($row['refundable_amount'] ?? 0) >= 0.01;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function isRefundedRow(array $row): bool
    {
        return ($row['status'] ?? '') === 'refunded'
            || (float) ($row['amount_refunded'] ?? 0) >= 0.01
            || in_array(($row['refund_status'] ?? ''), [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED], true);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int|string, mixed>  $leadsById
     * @param  Collection<int|string, mixed>  $providersById
     * @param  Collection<int|string, mixed>  $bookingsById
     * @return array{label: string|null, url: string|null}
     */
    private function linkedRecord(array $row, ?PaymentLink $link, mixed $paymentRequest, mixed $booking, Collection $leadsById, Collection $providersById, Collection $bookingsById): array
    {
        if ($link) {
            if ($link->purpose === PaymentLink::PURPOSE_LEAD && filled($link->context_id)) {
                $lead = $leadsById->get((int) $link->context_id) ?: $leadsById->get((string) $link->context_id);
                $label = translate('Lead').' #'.$link->context_id.($lead && filled($lead->name) ? ' '.$lead->name : '');
                if ($booking) {
                    $label .= ' · '.translate('Booking').' #'.($booking->readable_id ?: $booking->id);
                }

                return [
                    'label' => $label,
                    'url' => $lead ? route('admin.lead.show', $lead->id) : route('admin.payment-links.show', $link->id),
                ];
            }

            if ($link->purpose === PaymentLink::PURPOSE_PROVIDER) {
                $providerId = (string) ($link->payer_id ?: $link->context_id);
                $provider = $providerId !== '' ? $providersById->get($providerId) : null;
                $name = $provider
                    ? (trim((string) ($provider->company_name ?? '')) ?: trim((string) ($provider->contact_person_name ?? '')))
                    : trim((string) $link->payer_name);

                return [
                    'label' => translate('Provider').': '.($name !== '' ? $name : $providerId),
                    'url' => $providerId !== '' ? route('admin.provider.details', [$providerId, 'web_page' => 'payment']) : route('admin.payment-links.show', $link->id),
                ];
            }

            if ($booking) {
                return [
                    'label' => translate('Booking').' #'.($booking->readable_id ?: $booking->id),
                    'url' => route('admin.booking.details', [$booking->id, 'web_page' => 'details']),
                ];
            }
        }

        if ($booking) {
            return [
                'label' => translate('Booking').' #'.($booking->readable_id ?: $booking->id),
                'url' => route('admin.booking.details', [$booking->id, 'web_page' => 'details']),
            ];
        }

        if ($paymentRequest && (string) $paymentRequest->attribute === 'booking' && filled($paymentRequest->attribute_id)) {
            return [
                'label' => translate('Booking').' #'.$paymentRequest->attribute_id,
                'url' => null,
            ];
        }

        if (($row['note_booking_readable_id'] ?? '') !== '') {
            return [
                'label' => translate('Booking').' #'.$row['note_booking_readable_id'],
                'url' => null,
            ];
        }

        if (($row['note_purpose'] ?? '') === PaymentLink::PURPOSE_LEAD && ($row['note_context_id'] ?? '') !== '') {
            $lead = $leadsById->get((int) $row['note_context_id']);
            $label = translate('Lead').' #'.$row['note_context_id'].($lead && filled($lead->name) ? ' '.$lead->name : '');

            return [
                'label' => $label,
                'url' => $lead ? route('admin.lead.show', $lead->id) : null,
            ];
        }

        if (($row['note_purpose'] ?? '') === PaymentLink::PURPOSE_PROVIDER && ($row['note_context_id'] ?? '') !== '') {
            $provider = $providersById->get($row['note_context_id']);
            $name = $provider
                ? (trim((string) ($provider->company_name ?? '')) ?: trim((string) ($provider->contact_person_name ?? '')))
                : $row['note_context_id'];

            return [
                'label' => translate('Provider').': '.$name,
                'url' => $provider ? route('admin.provider.details', [$provider->id, 'web_page' => 'payment']) : null,
            ];
        }

        if ($link) {
            return [
                'label' => $link->purposeLabel(),
                'url' => route('admin.payment-links.show', $link->id),
            ];
        }

        return ['label' => null, 'url' => null];
    }

    /**
     * @return list<string>
     */
    private function phoneVariants(string $phone): array
    {
        $trimmed = trim($phone);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        return array_values(array_unique(array_filter([
            $trimmed,
            ltrim($trimmed, '+'),
            $trimmed !== '' ? '+'.ltrim($trimmed, '+') : '',
            $digits,
            $last10,
            $last10 !== '' ? '+91'.$last10 : '',
        ])));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function filter(Collection $rows, string $search, string $status, string $source, string $method = 'all', ?int $fromTs = null, ?int $toTs = null): Collection
    {
        return $rows->filter(function (array $row) use ($search, $status, $source, $method, $fromTs, $toTs) {
            if ($status === 'received' && ! $this->isReceivedRow($row)) {
                return false;
            }
            if ($status === 'refunded' && ! $this->isRefundedRow($row)) {
                return false;
            }
            if (in_array($status, ['failed', 'authorized'], true) && ($row['status'] ?? '') !== $status) {
                return false;
            }
            if ($source !== 'all' && ($row['source'] ?? '') !== $source) {
                return false;
            }
            if ($method !== 'all' && strtolower((string) ($row['method'] ?? '')) !== $method) {
                return false;
            }
            $paidAt = $row['paid_at'] ?? null;
            $paidTs = $paidAt instanceof Carbon ? $paidAt->getTimestamp() : (is_numeric($paidAt) ? (int) $paidAt : null);
            if ($fromTs && ($paidTs === null || $paidTs < $fromTs)) {
                return false;
            }
            if ($toTs && ($paidTs === null || $paidTs > $toTs)) {
                return false;
            }
            if ($search === '') {
                return true;
            }

            $haystack = strtolower(implode(' ', [
                $row['payment_id'] ?? '',
                $row['order_id'] ?? '',
                $row['email'] ?? '',
                $row['contact'] ?? '',
                $row['vpa'] ?? '',
                $row['payer_name'] ?? '',
                $row['record_label'] ?? '',
                $row['payment_request_id'] ?? '',
                $row['method'] ?? '',
            ]));

            return str_contains($haystack, strtolower($search));
        })->values();
    }

    public function forgetCache(): void
    {
        Cache::forever(self::CACHE_VERSION_KEY, ((int) Cache::get(self::CACHE_VERSION_KEY, 1)) + 1);
        Cache::forget(self::BALANCE_CACHE_KEY);
    }

    /**
     * @return array{payments: list<array<string, mixed>>, error: string|null, from: string, truncated?: bool}
     */
    private function fetchPayments(string $search, ?int $fromTs, ?int $toTs): array
    {
        if (is_callable($this->fetcher)) {
            $payments = ($this->fetcher)($search);

            return [
                'payments' => is_array($payments) ? $payments : [],
                'error' => null,
                'from' => 'test',
                'truncated' => false,
            ];
        }

        try {
            if (preg_match('/^pay_[A-Za-z0-9_]+$/', $search) === 1) {
                $payment = $this->api()->payment->fetch($search);

                return [
                    'payments' => [$this->entityToArray($payment)],
                    'error' => null,
                    'from' => 'razorpay',
                    'truncated' => false,
                ];
            }

            $cacheKey = self::CACHE_KEY.':'.((int) Cache::get(self::CACHE_VERSION_KEY, 1)).':'.md5(($fromTs ?? 'all').'|'.($toTs ?? 'all'));
            $cached = Cache::remember($cacheKey, 60, function () use ($fromTs, $toTs) {
                return $this->fetchWindow($fromTs, $toTs);
            });

            return [
                'payments' => is_array($cached['payments'] ?? null) ? $cached['payments'] : [],
                'error' => null,
                'from' => 'razorpay',
                'truncated' => (bool) ($cached['truncated'] ?? false),
            ];
        } catch (\Throwable $e) {
            return [
                'payments' => $this->localFallbackPayments(),
                'error' => $e->getMessage() !== '' ? $e->getMessage() : translate('Razorpay_is_not_configured'),
                'from' => 'local',
                'truncated' => false,
            ];
        }
    }

    /**
     * Razorpay returns newest payments first. Walking `to` reaches older receipts
     * even when skip stops returning rows.
     *
     * @return array{payments: list<array<string, mixed>>, truncated: bool}
     */
    private function fetchWindow(?int $fromTs, ?int $toTs): array
    {
        $api = $this->api();
        $items = [];
        $seen = [];
        $cursorTo = $toTs;
        $truncated = false;

        while (count($items) < self::FETCH_LIMIT) {
            $params = ['count' => 100];
            if ($fromTs) {
                $params['from'] = $fromTs;
            }
            if ($cursorTo) {
                $params['to'] = $cursorTo;
            }

            $batch = $this->collectionItems($api->payment->all($params));
            if ($batch === []) {
                break;
            }

            $oldest = null;
            $added = 0;
            foreach ($batch as $item) {
                $row = $this->entityToArray($item);
                $id = (string) ($row['id'] ?? '');
                $created = isset($row['created_at']) ? (int) $row['created_at'] : null;
                if ($created !== null) {
                    $oldest = $oldest === null ? $created : min($oldest, $created);
                }
                if ($id === '' || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $items[] = $row;
                $added++;
                if (count($items) >= self::FETCH_LIMIT) {
                    $truncated = true;
                    break;
                }
            }

            if (count($batch) < 100 || $oldest === null || $added === 0) {
                break;
            }

            $nextTo = $oldest - 1;
            if ($cursorTo !== null && $nextTo >= $cursorTo) {
                break;
            }
            if ($fromTs && $nextTo < $fromTs) {
                break;
            }
            $cursorTo = $nextTo;
        }

        if (! $truncated && count($items) >= self::FETCH_LIMIT) {
            $truncated = true;
        }

        return [
            'payments' => $items,
            'truncated' => $truncated,
        ];
    }

    private function dayStart(string $date, string $tz): ?int
    {
        if ($date === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        return Carbon::parse($date, $tz)->startOfDay()->getTimestamp();
    }

    private function dayEnd(string $date, string $tz): ?int
    {
        if ($date === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        return Carbon::parse($date, $tz)->endOfDay()->getTimestamp();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function localFallbackPayments(): array
    {
        $rows = [];

        if (Schema::hasTable('payment_links')) {
            foreach (PaymentLink::query()->whereIn('status', [PaymentLink::STATUS_PAID, PaymentLink::STATUS_REFUNDED])->latest('paid_at')->limit(200)->get() as $link) {
                if (! filled($link->razorpay_payment_id)) {
                    continue;
                }
                $refundedAmount = Schema::hasColumn('payment_links', 'refunded_amount') ? (float) $link->refunded_amount : 0.0;
                $fullyRefunded = $link->status === PaymentLink::STATUS_REFUNDED || ($refundedAmount + 0.009 >= (float) $link->amount && $refundedAmount > 0);
                $rows[$link->razorpay_payment_id] = [
                    'id' => $link->razorpay_payment_id,
                    'order_id' => $link->razorpay_order_id,
                    'amount' => (int) round(((float) $link->amount) * 100),
                    'amount_refunded' => (int) round($refundedAmount * 100),
                    'currency' => $link->currency_code ?: 'INR',
                    'status' => $fullyRefunded ? 'refunded' : 'captured',
                    'captured' => true,
                    'email' => $link->payer_email,
                    'contact' => $link->payer_phone,
                    'created_at' => optional($link->paid_at)->timestamp,
                    'notes' => ['payment_request_id' => $link->payment_request_id],
                    'method' => 'razorpay',
                ];
            }
        }

        if (Schema::hasTable('payment_requests')) {
            foreach (PaymentRequest::query()->where('is_paid', 1)->where('payment_method', 'razor_pay')->latest('updated_at')->limit(200)->get() as $request) {
                $txn = trim((string) $request->transaction_id);
                if ($txn === '' || isset($rows[$txn])) {
                    continue;
                }
                $payer = json_decode((string) $request->payer_information, true);
                $rows[$txn] = [
                    'id' => $txn,
                    'amount' => (int) round(((float) $request->payment_amount) * 100),
                    'currency' => $request->currency_code ?: 'INR',
                    'status' => 'captured',
                    'captured' => true,
                    'email' => is_array($payer) ? ($payer['email'] ?? '') : '',
                    'contact' => is_array($payer) ? ($payer['phone'] ?? '') : '',
                    'created_at' => optional($request->updated_at)->timestamp,
                    'notes' => ['payment_request_id' => $request->id],
                    'method' => 'razorpay',
                ];
            }
        }

        if (Schema::hasTable('razorpay_webhook_logs')) {
            foreach (RazorpayWebhookLog::query()->whereIn('result', ['completed', 'already_completed'])->latest()->limit(200)->get() as $log) {
                $txn = trim((string) $log->razorpay_payment_id);
                if ($txn === '' || isset($rows[$txn])) {
                    continue;
                }
                $entity = is_array($log->payload['payload']['payment']['entity'] ?? null)
                    ? $log->payload['payload']['payment']['entity']
                    : [];
                $rows[$txn] = $entity !== [] ? $entity : [
                    'id' => $txn,
                    'order_id' => $log->razorpay_order_id,
                    'amount' => $log->paid_amount !== null ? (int) round(((float) $log->paid_amount) * 100) : 0,
                    'status' => 'captured',
                    'captured' => true,
                    'created_at' => optional($log->created_at)->timestamp,
                    'notes' => ['payment_request_id' => $log->payment_request_id],
                ];
            }
        }

        return array_values($rows);
    }

    private function api(): \Razorpay\Api\Api
    {
        $api = $this->razorpay->configureApiFromGatewaySettings();
        if (! $api) {
            throw new \RuntimeException(translate('Razorpay_is_not_configured'));
        }

        return $api;
    }

    /**
     * @return list<mixed>
     */
    private function collectionItems(mixed $page): array
    {
        if (is_array($page)) {
            return array_values($page['items'] ?? []);
        }
        if (is_object($page) && isset($page['items'])) {
            return array_values((array) $page['items']);
        }
        if (is_object($page) && method_exists($page, 'toArray')) {
            $array = $page->toArray();

            return array_values($array['items'] ?? []);
        }

        return [];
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

    /**
     * @param  array<string, mixed>  $row
     */
    private function instrumentLabel(array $row): string
    {
        $method = strtoupper((string) ($row['method'] ?? ''));
        if (($row['vpa'] ?? '') !== '') {
            return trim($method.' · '.$row['vpa']);
        }
        if (($row['card_last4'] ?? '') !== '') {
            return trim(($row['card_network'] ?: $method).' · **** '.$row['card_last4']);
        }
        if (($row['bank'] ?? '') !== '') {
            return trim($method.' · '.$row['bank']);
        }
        if (($row['wallet'] ?? '') !== '') {
            return trim($method.' · '.$row['wallet']);
        }

        return $method !== '' ? $method : '—';
    }
}
