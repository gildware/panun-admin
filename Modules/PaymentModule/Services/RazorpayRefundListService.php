<?php

namespace Modules\PaymentModule\Services;

use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\RazorpayRefund;

final class RazorpayRefundListService
{
    public const CACHE_KEY = 'razorpay_refunds_v1';

    public const FETCH_LIMIT = 500;

    public const STATUSES = ['all', 'pending', 'processed', 'failed'];

    public function __construct(
        private readonly RazorpayCheckoutCompletionService $razorpay,
        private readonly RazorpayReceivedPaymentService $receivedPayments,
        private $refundFetcher = null,
        private $paymentFetcher = null,
    ) {}

    /**
     * @param  array{search?: string, status?: string, period?: string, date_from?: string, date_to?: string, page?: int, per_page?: int}  $filters
     * @return array{refunds: LengthAwarePaginator, summary: array<string, mixed>, fetch_error: string|null, fetched_from: string, range: array<string, mixed>}
     */
    public function list(array $filters = []): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? 'all'));
        $range = $this->receivedPayments->resolveRange($filters);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(10, min(50, (int) ($filters['per_page'] ?? 25)));

        if (! in_array($status, self::STATUSES, true)) {
            $status = 'all';
        }

        $exactRefund = preg_match('/^rfnd_[A-Za-z0-9_]+$/', $search) === 1;
        $exactPayment = preg_match('/^pay_[A-Za-z0-9_]+$/', $search) === 1;
        $fromTs = ($exactRefund || $exactPayment) ? null : $range['from_ts'];
        $toTs = ($exactRefund || $exactPayment) ? null : $range['to_ts'];

        $fetched = $this->fetchRefunds($search, $fromTs, $toTs);
        if ($fetched['from'] === 'razorpay') {
            $this->syncLocalRefunds($fetched['refunds']);
        }

        $rows = $this->enrich($fetched['refunds']);
        $windowRows = $this->filter($rows, '', 'all', $fromTs, $toTs);
        $filtered = $this->filter($rows, $search, $status, $fromTs, $toTs);

        $paginator = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $pending = $windowRows->where('status', RazorpayRefund::STATUS_PENDING);
        $processed = $windowRows->where('status', RazorpayRefund::STATUS_PROCESSED);
        $failed = $windowRows->where('status', RazorpayRefund::STATUS_FAILED);

        return [
            'refunds' => $paginator,
            'summary' => [
                'total' => $windowRows->count(),
                'pending' => $pending->count(),
                'processed' => $processed->count(),
                'failed' => $failed->count(),
                'processed_amount' => round((float) $processed->sum(fn (array $row) => (float) ($row['amount'] ?? 0)), 2),
                'pending_amount' => round((float) $pending->sum(fn (array $row) => (float) ($row['amount'] ?? 0)), 2),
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
     * @param  list<array<string, mixed>>  $refunds
     * @return Collection<int, array<string, mixed>>
     */
    public function enrich(array $refunds): Collection
    {
        $normalized = collect($refunds)
            ->map(fn ($refund) => $this->normalizeRefund(is_array($refund) ? $refund : []))
            ->filter(fn (array $row) => $row['refund_id'] !== '' || $row['payment_id'] !== '')
            ->values();

        $paymentIds = $normalized->pluck('payment_id')->filter()->unique()->values()->all();
        $payments = $this->paymentsById($paymentIds);
        $enrichedPayments = $this->receivedPayments->enrich(array_values($payments))->keyBy('payment_id');
        $localByRefundId = $this->localRefundsById($normalized->pluck('refund_id')->filter()->unique()->values()->all());
        $localByPayment = $this->receivedPayments->refundsForPayments($paymentIds);

        return $normalized->map(function (array $row) use ($enrichedPayments, $localByRefundId, $localByPayment) {
            $payment = $enrichedPayments->get($row['payment_id'], []);
            $local = $row['refund_id'] !== '' ? $localByRefundId->get($row['refund_id']) : null;
            if (! $local && $row['payment_id'] !== '') {
                $local = collect($localByPayment->get($row['payment_id'], collect()))
                    ->first(fn ($item) => (string) ($item->razorpay_refund_id ?? '') === $row['refund_id']
                        || ((string) ($item->razorpay_refund_id ?? '') === '' && abs((float) $item->amount - (float) $row['amount']) < 0.009));
            }

            if ($local) {
                $localStatus = strtolower((string) $local->status);
                if (in_array($localStatus, [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED, RazorpayRefund::STATUS_FAILED], true)
                    && $row['status'] === RazorpayRefund::STATUS_PENDING
                    && $localStatus !== RazorpayRefund::STATUS_PENDING
                ) {
                    $row['status'] = $localStatus;
                }
                $row['note'] = (string) ($local->note ?: $row['note']);
                if (($row['speed_processed'] ?? '') === '' && filled($local->speed)) {
                    $row['speed'] = (string) $local->speed;
                }
                $row['local_id'] = (string) $local->id;
                $row['payment_link_id'] = (string) ($local->payment_link_id ?: ($payment['payment_link_id'] ?? ''));
                $row['booking_id'] = (string) ($local->booking_id ?: ($payment['booking_id'] ?? ''));
            } else {
                $row['payment_link_id'] = (string) ($payment['payment_link_id'] ?? '');
                $row['booking_id'] = (string) ($payment['booking_id'] ?? '');
            }

            $row['status_label'] = $this->statusLabel($row['status']);
            $row['speed_label'] = $this->speedLabel((string) ($row['speed_processed'] ?: $row['speed']));
            $row['payer_name'] = (string) ($payment['payer_name'] ?? '—');
            $row['contact'] = (string) ($payment['contact'] ?? '');
            $row['email'] = (string) ($payment['email'] ?? '');
            $row['destination'] = (string) ($payment['instrument'] ?? '');
            if ($row['destination'] === '' || $row['destination'] === '—') {
                $row['destination'] = (string) ($payment['vpa'] ?? $payment['method'] ?? '');
            }
            $transfer = $this->transferState($row);
            $row['transfer_status'] = $transfer['status'];
            $row['transfer_label'] = $transfer['label'];
            $row['transfer_hint'] = $transfer['hint'];
            $row['transfer_remark'] = $transfer['remark'];
            $row['record_label'] = (string) ($payment['record_label'] ?? '—');
            $row['record_url'] = $payment['record_url'] ?? null;
            $row['source'] = (string) ($payment['source'] ?? '');
            $row['source_label'] = (string) ($payment['source_label'] ?? '—');
            $row['order_id'] = (string) ($row['order_id'] ?: ($payment['order_id'] ?? ''));
            $row['payment_amount'] = isset($payment['amount']) ? (float) $payment['amount'] : null;
            $row['payment_link_url'] = $row['payment_link_id'] !== ''
                ? route('admin.payment-links.show', $row['payment_link_id'])
                : null;

            return $row;
        })->sortByDesc(fn (array $row) => $row['created_at_ts'] ?? 0)->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function filter(Collection $rows, string $search, string $status, ?int $fromTs = null, ?int $toTs = null): Collection
    {
        $search = strtolower(trim($search));

        return $rows->filter(function (array $row) use ($search, $status, $fromTs, $toTs) {
            if ($status !== '' && $status !== 'all' && ($row['status'] ?? '') !== $status) {
                return false;
            }

            $created = $row['created_at_ts'] ?? null;
            if ($fromTs && ($created === null || $created < $fromTs)) {
                return false;
            }
            if ($toTs && ($created === null || $created > $toTs)) {
                return false;
            }

            if ($search === '') {
                return true;
            }

            $haystack = strtolower(implode(' ', [
                $row['refund_id'] ?? '',
                $row['payment_id'] ?? '',
                $row['order_id'] ?? '',
                $row['payer_name'] ?? '',
                $row['contact'] ?? '',
                $row['email'] ?? '',
                $row['record_label'] ?? '',
                $row['note'] ?? '',
                $row['status'] ?? '',
                $row['status_label'] ?? '',
                $row['transfer_label'] ?? '',
                $row['arn'] ?? '',
            ]));

            return str_contains($haystack, $search);
        })->values();
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            RazorpayRefund::STATUS_PENDING => translate('Refund_pending'),
            RazorpayRefund::STATUS_PROCESSED => translate('Refund_processed'),
            RazorpayRefund::STATUS_FAILED => translate('Refund_failed'),
            default => $status !== '' ? ucfirst($status) : '—',
        };
    }

    public function speedLabel(string $speed): string
    {
        return in_array($speed, ['instant', 'optimum'], true)
            ? translate('Instant_refund')
            : translate('Normal_refund_5_7_days');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{status: string, label: string, hint: string, remark: string}
     */
    public function transferState(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $speed = strtolower((string) ($row['speed_processed'] ?: ($row['speed'] ?? '')));
        $reference = trim((string) ($row['arn'] ?? ''));
        $destination = trim((string) ($row['destination'] ?? ''));
        if ($destination === '' || $destination === '—') {
            $destination = translate('Original_payment_method');
        }
        $instant = in_array($speed, ['instant', 'optimum'], true);
        $replace = [
            ':destination' => $destination,
            ':reference' => $reference !== '' ? $reference : translate('Not_available_yet'),
        ];

        if ($status === RazorpayRefund::STATUS_FAILED) {
            return [
                'status' => 'failed',
                'label' => translate('Refund_not_transferred'),
                'hint' => translate('Refund_transfer_failed_hint'),
                'remark' => strtr(translate('Refund_remark_failed'), $replace),
            ];
        }

        if ($status === RazorpayRefund::STATUS_PENDING) {
            return [
                'status' => 'pending',
                'label' => translate('Waiting_for_Razorpay'),
                'hint' => translate('Refund_transfer_pending_hint'),
                'remark' => strtr(translate('Refund_remark_pending'), $replace),
            ];
        }

        if ($instant) {
            return [
                'status' => 'instant',
                'label' => translate('Transferred_instantly'),
                'hint' => translate('Refund_transfer_instant_hint'),
                'remark' => strtr(translate('Refund_remark_instant'), $replace),
            ];
        }

        if ($reference !== '') {
            return [
                'status' => 'credit_pending',
                'label' => translate('Credit_pending'),
                'hint' => translate('Refund_transfer_sent_hint'),
                'remark' => strtr(translate('Refund_remark_credit_pending'), $replace),
            ];
        }

        return [
            'status' => 'processed',
            'label' => translate('Processed_by_Razorpay'),
            'hint' => translate('Refund_transfer_processed_hint'),
            'remark' => strtr(translate('Refund_remark_processed'), $replace),
        ];
    }

    /**
     * @param  array<string, mixed>  $refund
     * @return array<string, mixed>
     */
    public function normalizeRefund(array $refund): array
    {
        $createdAt = isset($refund['created_at']) ? (int) $refund['created_at'] : null;
        $status = strtolower((string) ($refund['status'] ?? RazorpayRefund::STATUS_PENDING));
        if (! in_array($status, [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED, RazorpayRefund::STATUS_FAILED], true)) {
            $status = RazorpayRefund::STATUS_PENDING;
        }

        $acquirer = is_array($refund['acquirer_data'] ?? null) ? $refund['acquirer_data'] : [];
        $notes = $refund['notes'] ?? [];
        if (! is_array($notes)) {
            $notes = [];
        }
        $bankReference = trim((string) ($acquirer['arn'] ?? $acquirer['rrn'] ?? $acquirer['utr'] ?? $refund['arn'] ?? ''));
        $speedRequested = strtolower((string) ($refund['speed_requested'] ?? $refund['speed'] ?? ''));
        $speedProcessed = strtolower((string) ($refund['speed_processed'] ?? ''));

        $amount = isset($refund['amount']) ? round(((int) $refund['amount']) / 100, 2) : 0.0;
        if ($amount < 0.01 && isset($refund['amount_rupees'])) {
            $amount = round((float) $refund['amount_rupees'], 2);
        }

        return [
            'refund_id' => (string) ($refund['id'] ?? $refund['razorpay_refund_id'] ?? ''),
            'payment_id' => (string) ($refund['payment_id'] ?? $refund['razorpay_payment_id'] ?? ''),
            'order_id' => (string) ($refund['order_id'] ?? $refund['razorpay_order_id'] ?? ''),
            'amount' => $amount,
            'currency' => strtoupper((string) ($refund['currency'] ?? $refund['currency_code'] ?? 'INR')),
            'status' => $status,
            'speed' => $speedProcessed !== '' ? $speedProcessed : ($speedRequested !== '' ? $speedRequested : 'normal'),
            'speed_requested' => $speedRequested,
            'speed_processed' => $speedProcessed,
            'note' => (string) ($notes['reason'] ?? $refund['note'] ?? ''),
            'receipt' => (string) ($refund['receipt'] ?? ''),
            'arn' => $bankReference,
            'batch_id' => (string) ($refund['batch_id'] ?? ''),
            'created_at_ts' => $createdAt,
            'created_at_label' => $createdAt ? Carbon::createFromTimestamp($createdAt)->format('d M Y, h:i A') : null,
            'local_id' => '',
            'payment_link_id' => '',
            'booking_id' => '',
        ];
    }

    /**
     * @return array{refunds: list<array<string, mixed>>, error: string|null, from: string, truncated?: bool}
     */
    private function fetchRefunds(string $search, ?int $fromTs, ?int $toTs): array
    {
        if (is_callable($this->refundFetcher)) {
            $refunds = ($this->refundFetcher)($search);

            return [
                'refunds' => is_array($refunds) ? $refunds : [],
                'error' => null,
                'from' => 'test',
                'truncated' => false,
            ];
        }

        try {
            if (preg_match('/^rfnd_[A-Za-z0-9_]+$/', $search) === 1) {
                $refund = $this->api()->refund->fetch($search);

                return [
                    'refunds' => [$this->entityToArray($refund)],
                    'error' => null,
                    'from' => 'razorpay',
                    'truncated' => false,
                ];
            }

            if (preg_match('/^pay_[A-Za-z0-9_]+$/', $search) === 1) {
                $page = $this->api()->payment->fetch($search)->refunds();

                return [
                    'refunds' => array_map(fn ($item) => $this->entityToArray($item), $this->collectionItems($page)),
                    'error' => null,
                    'from' => 'razorpay',
                    'truncated' => false,
                ];
            }

            $cacheKey = self::CACHE_KEY.':'.((int) Cache::get(RazorpayReceivedPaymentService::CACHE_VERSION_KEY, 1)).':'.md5(($fromTs ?? 'all').'|'.($toTs ?? 'all'));
            $cached = Cache::remember($cacheKey, 60, function () use ($fromTs, $toTs) {
                return $this->fetchWindow($fromTs, $toTs);
            });

            return [
                'refunds' => is_array($cached['refunds'] ?? null) ? $cached['refunds'] : [],
                'error' => null,
                'from' => 'razorpay',
                'truncated' => (bool) ($cached['truncated'] ?? false),
            ];
        } catch (\Throwable $e) {
            return [
                'refunds' => $this->localFallbackRefunds(),
                'error' => $e->getMessage() !== '' ? $e->getMessage() : translate('Razorpay_is_not_configured'),
                'from' => 'local',
                'truncated' => false,
            ];
        }
    }

    /**
     * @return array{refunds: list<array<string, mixed>>, truncated: bool}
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

            $batch = $this->collectionItems($api->refund->all($params));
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
            'refunds' => $items,
            'truncated' => $truncated,
        ];
    }

    /**
     * @param  list<string>  $paymentIds
     * @return array<string, array<string, mixed>>
     */
    private function paymentsById(array $paymentIds): array
    {
        $payments = [];
        foreach ($paymentIds as $paymentId) {
            $paymentId = trim((string) $paymentId);
            if ($paymentId === '') {
                continue;
            }

            try {
                if (is_callable($this->paymentFetcher)) {
                    $payment = ($this->paymentFetcher)($paymentId);
                } elseif (is_callable($this->refundFetcher)) {
                    $payment = ['id' => $paymentId];
                } else {
                    $payment = $this->entityToArray($this->api()->payment->fetch($paymentId));
                }
            } catch (\Throwable) {
                $payment = ['id' => $paymentId];
            }

            if (is_array($payment) && ($payment['id'] ?? '') !== '') {
                $payments[$paymentId] = $payment;
            }
        }

        return $payments;
    }

    /**
     * @param  list<array<string, mixed>>  $refunds
     */
    private function syncLocalRefunds(array $refunds): void
    {
        if (! Schema::hasTable('razorpay_refunds')) {
            return;
        }

        foreach ($refunds as $refund) {
            $entity = is_array($refund) ? $refund : [];
            $refundId = trim((string) ($entity['id'] ?? ''));
            $paymentId = trim((string) ($entity['payment_id'] ?? ''));
            if ($refundId === '' || $paymentId === '') {
                continue;
            }

            $status = strtolower((string) ($entity['status'] ?? RazorpayRefund::STATUS_PENDING));
            if (! in_array($status, [RazorpayRefund::STATUS_PENDING, RazorpayRefund::STATUS_PROCESSED, RazorpayRefund::STATUS_FAILED], true)) {
                $status = RazorpayRefund::STATUS_PENDING;
            }
            $amount = isset($entity['amount']) ? round(((int) $entity['amount']) / 100, 2) : 0.0;

            $row = RazorpayRefund::query()->where('razorpay_refund_id', $refundId)->first();
            if ($row) {
                $row->status = $status;
                $row->payload = $entity;
                if ($amount >= 0.01) {
                    $row->amount = $amount;
                }
                $row->save();

                continue;
            }

            $link = Schema::hasTable('payment_links')
                ? PaymentLink::query()->where('razorpay_payment_id', $paymentId)->first()
                : null;

            RazorpayRefund::query()->create([
                'razorpay_payment_id' => $paymentId,
                'razorpay_refund_id' => $refundId,
                'amount' => $amount > 0 ? $amount : 0,
                'currency_code' => strtoupper((string) ($entity['currency'] ?? 'INR')),
                'status' => $status,
                'speed' => (string) ($entity['speed_processed'] ?? $entity['speed_requested'] ?? 'normal'),
                'note' => 'Synced from Razorpay',
                'payment_link_id' => $link?->id,
                'payload' => $entity,
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function localFallbackRefunds(): array
    {
        if (! Schema::hasTable('razorpay_refunds')) {
            return [];
        }

        return RazorpayRefund::query()
            ->latest()
            ->limit(self::FETCH_LIMIT)
            ->get()
            ->map(function (RazorpayRefund $refund) {
                $payload = is_array($refund->payload) ? $refund->payload : [];

                return array_merge($payload, [
                    'id' => $refund->razorpay_refund_id ?: $refund->id,
                    'payment_id' => $refund->razorpay_payment_id,
                    'amount' => (int) round(((float) $refund->amount) * 100),
                    'currency' => $refund->currency_code ?: 'INR',
                    'status' => $refund->status,
                    'speed_processed' => $refund->speed,
                    'created_at' => optional($refund->created_at)->timestamp,
                    'notes' => array_filter(['reason' => $refund->note]),
                ]);
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $refundIds
     * @return Collection<string, RazorpayRefund>
     */
    private function localRefundsById(array $refundIds): Collection
    {
        if ($refundIds === [] || ! Schema::hasTable('razorpay_refunds')) {
            return collect();
        }

        return RazorpayRefund::query()
            ->whereIn('razorpay_refund_id', $refundIds)
            ->get()
            ->keyBy('razorpay_refund_id');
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
            return array_values($page['items'] ?? $page);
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
}
