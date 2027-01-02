<?php

namespace Modules\PaymentModule\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\BookingModule\Entities\Booking;
use Modules\PaymentModule\Entities\RazorpayPayout;
use Modules\PaymentModule\Entities\Setting;
use Modules\PaymentModule\Exceptions\RazorpayXException;
use Modules\UserManagement\Entities\User;

final class RazorpayPayoutService
{
    public const SETTINGS_KEY = 'razorpayx_payout';

    public const CAPABILITY_CACHE_KEY = 'razorpayx_payout_capability';

    public const PURPOSES = ['refund', 'cashback', 'payout'];

    public function __construct(
        private readonly RazorpayXClient $client,
        private readonly RazorpayCheckoutCompletionService $razorpay,
    ) {}

    /**
     * @return array{account_number: string}
     */
    public function settings(): array
    {
        $account = trim((string) env('RAZORPAYX_ACCOUNT_NUMBER', ''));

        if (Schema::hasTable('addon_settings')) {
            $row = Setting::query()
                ->where('key_name', self::SETTINGS_KEY)
                ->where('settings_type', 'payout_config')
                ->first();
            $values = is_array($row?->live_values) ? $row->live_values : [];
            $stored = trim((string) ($values['account_number'] ?? ''));
            if ($stored !== '') {
                $account = $stored;
            }
        }

        return ['account_number' => $account];
    }

    public function saveAccountNumber(string $accountNumber): void
    {
        $accountNumber = preg_replace('/\s+/', '', trim($accountNumber)) ?? '';
        if ($accountNumber === '' || preg_match('/^[A-Za-z0-9]{6,32}$/', $accountNumber) !== 1) {
            throw ValidationException::withMessages([
                'account_number' => translate('RazorpayX_account_number_required'),
            ]);
        }

        Setting::query()->updateOrCreate(
            ['key_name' => self::SETTINGS_KEY, 'settings_type' => 'payout_config'],
            [
                'live_values' => ['account_number' => $accountNumber],
                'test_values' => ['account_number' => $accountNumber],
                'mode' => 'live',
                'is_active' => 1,
            ]
        );

        Cache::forget(self::CAPABILITY_CACHE_KEY);
    }

    /**
     * @return array{status: string, ready: bool, message: string, account_number_set: bool, razorpay_error: string|null}
     */
    public function capability(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CAPABILITY_CACHE_KEY);
        }

        return Cache::remember(self::CAPABILITY_CACHE_KEY, 60, function () {
            return $this->probeCapability();
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function send(array $input, ?string $adminId = null): RazorpayPayout
    {
        $kind = (string) ($input['kind'] ?? RazorpayPayout::KIND_LINK);
        if (! in_array($kind, [RazorpayPayout::KIND_LINK, RazorpayPayout::KIND_BANK, RazorpayPayout::KIND_UPI], true)) {
            throw ValidationException::withMessages(['kind' => translate('Payout_method_invalid')]);
        }

        $amount = round((float) ($input['amount'] ?? 0), 2);
        if ($amount < 1) {
            throw ValidationException::withMessages(['amount' => translate('Payout_amount_minimum')]);
        }

        $purpose = (string) ($input['purpose'] ?? 'refund');
        if (! in_array($purpose, self::PURPOSES, true)) {
            $purpose = 'refund';
        }

        $recipient = $this->resolveRecipient($input);
        $accountNumber = $this->settings()['account_number'];
        if ($accountNumber === '') {
            throw ValidationException::withMessages([
                'account_number' => translate('RazorpayX_account_number_missing'),
            ]);
        }

        $capability = $this->capability(true);
        if (! $capability['ready'] && $capability['status'] !== 'missing_account_number') {
            throw ValidationException::withMessages([
                'payout' => $capability['message'],
            ]);
        }

        $note = trim((string) ($input['note'] ?? ''));
        $bookingId = trim((string) ($input['booking_id'] ?? ''));
        if ($bookingId !== '' && Schema::hasTable('bookings') && ! Booking::query()->where('id', $bookingId)->exists()) {
            $bookingId = '';
        }

        try {
            $created = $kind === RazorpayPayout::KIND_LINK
                ? $this->createPayoutLink($accountNumber, $recipient, $amount, $purpose, $note, $bookingId)
                : $this->createDirectPayout($accountNumber, $kind, $recipient, $input, $amount, $purpose, $note, $bookingId);
        } catch (RazorpayXException $e) {
            Cache::forget(self::CAPABILITY_CACHE_KEY);
            throw ValidationException::withMessages(['payout' => $e->userMessage]);
        }

        return RazorpayPayout::query()->create([
            'kind' => $kind,
            'razorpay_payout_id' => $created['razorpay_payout_id'],
            'razorpay_payout_link_id' => $created['razorpay_payout_link_id'],
            'razorpay_contact_id' => $created['razorpay_contact_id'],
            'razorpay_fund_account_id' => $created['razorpay_fund_account_id'],
            'customer_id' => $recipient['customer_id'],
            'booking_id' => $bookingId !== '' ? $bookingId : null,
            'recipient_name' => $recipient['name'],
            'recipient_phone' => $recipient['phone'],
            'recipient_email' => $recipient['email'],
            'amount' => $amount,
            'currency_code' => 'INR',
            'purpose' => $purpose,
            'mode' => $created['mode'],
            'destination_label' => $created['destination_label'],
            'status' => $created['status'],
            'short_url' => $created['short_url'],
            'utr' => $created['utr'],
            'note' => $note !== '' ? $note : null,
            'failure_reason' => $created['failure_reason'],
            'created_by' => $adminId,
            'payload' => $created['payload'],
        ]);
    }

    public function refresh(RazorpayPayout $payout): RazorpayPayout
    {
        try {
            if ($payout->kind === RazorpayPayout::KIND_LINK && filled($payout->razorpay_payout_link_id)) {
                $payload = $this->client->request('GET', 'payout-links/'.$payout->razorpay_payout_link_id);
                $this->applyLinkPayload($payout, $payload);
            } elseif (filled($payout->razorpay_payout_id)) {
                $payload = $this->client->request('GET', 'payouts/'.$payout->razorpay_payout_id);
                $this->applyPayoutPayload($payout, $payload);
            }
        } catch (RazorpayXException $e) {
            throw ValidationException::withMessages(['payout' => $e->userMessage]);
        }

        return $payout->fresh() ?? $payout;
    }

    public function cancel(RazorpayPayout $payout): RazorpayPayout
    {
        if (! $payout->canCancel()) {
            throw ValidationException::withMessages([
                'payout' => translate('Payout_link_cannot_be_cancelled'),
            ]);
        }

        try {
            $payload = $this->client->request('POST', 'payout-links/'.$payout->razorpay_payout_link_id.'/cancel');
            $this->applyLinkPayload($payout, $payload);
        } catch (RazorpayXException $e) {
            throw ValidationException::withMessages(['payout' => $e->userMessage]);
        }

        return $payout->fresh() ?? $payout;
    }

    /**
     * @param  array{search?: string, status?: string, page?: int}  $filters
     * @return array{payouts: LengthAwarePaginator, summary: array<string, int|float>}
     */
    public function list(array $filters = []): array
    {
        $empty = RazorpayPayout::query()->whereRaw('1 = 0')->paginate(25);
        if (! Schema::hasTable('razorpay_payouts')) {
            return [
                'payouts' => $empty,
                'summary' => $this->emptySummary(),
            ];
        }

        $query = RazorpayPayout::query()->with(['customer', 'booking'])->latest();
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? 'all'));

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($builder) use ($like) {
                $builder->where('recipient_name', 'like', $like)
                    ->orWhere('recipient_phone', 'like', $like)
                    ->orWhere('recipient_email', 'like', $like)
                    ->orWhere('razorpay_payout_id', 'like', $like)
                    ->orWhere('razorpay_payout_link_id', 'like', $like)
                    ->orWhere('utr', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhere('destination_label', 'like', $like);
            });
        }

        $payouts = $query->paginate(25)->appends(array_filter([
            'tab' => 'payouts',
            'search' => $search !== '' ? $search : null,
            'payout_status' => $status !== 'all' ? $status : null,
        ]));

        return [
            'payouts' => $payouts,
            'summary' => [
                'total' => RazorpayPayout::query()->count(),
                'pending' => RazorpayPayout::query()->whereIn('status', [
                    RazorpayPayout::STATUS_PENDING,
                    RazorpayPayout::STATUS_ISSUED,
                    RazorpayPayout::STATUS_PROCESSING,
                    RazorpayPayout::STATUS_QUEUED,
                ])->count(),
                'processed' => RazorpayPayout::query()->where('status', RazorpayPayout::STATUS_PROCESSED)->count(),
                'failed' => RazorpayPayout::query()->whereIn('status', [
                    RazorpayPayout::STATUS_FAILED,
                    RazorpayPayout::STATUS_REVERSED,
                    RazorpayPayout::STATUS_CANCELLED,
                ])->count(),
                'processed_amount' => (float) RazorpayPayout::query()->where('status', RazorpayPayout::STATUS_PROCESSED)->sum('amount'),
                'pending_amount' => (float) RazorpayPayout::query()->whereIn('status', [
                    RazorpayPayout::STATUS_PENDING,
                    RazorpayPayout::STATUS_ISSUED,
                    RazorpayPayout::STATUS_PROCESSING,
                    RazorpayPayout::STATUS_QUEUED,
                ])->sum('amount'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, error: string|null}
     */
    public function handleWebhook(array $payload): array
    {
        $event = (string) ($payload['event'] ?? '');
        if (! Schema::hasTable('razorpay_payouts')) {
            return ['status' => 'ignored', 'error' => null];
        }

        if (str_starts_with($event, 'payout.link.') || str_starts_with($event, 'payout_link.')) {
            $entity = $payload['payload']['payout_link']['entity'] ?? $payload['payload']['payout']['entity'] ?? null;
            if (! is_array($entity)) {
                return ['status' => 'invalid_payload', 'error' => 'Missing payout link entity'];
            }
            $id = trim((string) ($entity['id'] ?? ''));
            $row = RazorpayPayout::query()->where('razorpay_payout_link_id', $id)->first();
            if (! $row) {
                return ['status' => 'ignored', 'error' => null];
            }
            $this->applyLinkPayload($row, $entity);

            return ['status' => 'payout_link_'.$row->fresh()?->status, 'error' => null];
        }

        if (str_starts_with($event, 'payout.')) {
            $entity = $payload['payload']['payout']['entity'] ?? null;
            if (! is_array($entity)) {
                return ['status' => 'invalid_payload', 'error' => 'Missing payout entity'];
            }
            $id = trim((string) ($entity['id'] ?? ''));
            $row = RazorpayPayout::query()->where('razorpay_payout_id', $id)->first();
            if (! $row) {
                $linkId = trim((string) ($entity['payout_link_id'] ?? ''));
                if ($linkId !== '') {
                    $row = RazorpayPayout::query()->where('razorpay_payout_link_id', $linkId)->first();
                }
            }
            if (! $row) {
                return ['status' => 'ignored', 'error' => null];
            }
            $this->applyPayoutPayload($row, $entity);

            return ['status' => 'payout_'.$row->fresh()?->status, 'error' => null];
        }

        return ['status' => 'ignored', 'error' => null];
    }

    /**
     * @return array{id: string, name: string, phone: string, email: string}|null
     */
    public function customerPrefill(?string $customerId): ?array
    {
        $customerId = trim((string) $customerId);
        if ($customerId === '' || ! Schema::hasTable('users')) {
            return null;
        }

        $customer = User::query()->where('id', $customerId)->first();
        if (! $customer) {
            return null;
        }

        return [
            'id' => (string) $customer->id,
            'name' => trim(($customer->first_name ?? '').' '.($customer->last_name ?? '')),
            'phone' => (string) ($customer->phone ?? ''),
            'email' => (string) ($customer->email ?? ''),
        ];
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            RazorpayPayout::STATUS_ISSUED => translate('Payout_link_issued'),
            RazorpayPayout::STATUS_PROCESSING => translate('Payout_processing'),
            RazorpayPayout::STATUS_PROCESSED => translate('Payout_processed'),
            RazorpayPayout::STATUS_FAILED => translate('Payout_failed'),
            RazorpayPayout::STATUS_CANCELLED => translate('Payout_cancelled'),
            RazorpayPayout::STATUS_REVERSED => translate('Payout_reversed'),
            RazorpayPayout::STATUS_QUEUED => translate('Payout_queued'),
            default => translate('Payout_pending'),
        };
    }

    public function kindLabel(string $kind): string
    {
        return match ($kind) {
            RazorpayPayout::KIND_BANK => translate('Payout_to_bank'),
            RazorpayPayout::KIND_UPI => translate('Payout_to_upi'),
            default => translate('Payout_link'),
        };
    }

    /**
     * @return array{status: string, ready: bool, message: string, account_number_set: bool, razorpay_error: string|null}
     */
    private function probeCapability(): array
    {
        $accountSet = $this->settings()['account_number'] !== '';

        if ($this->razorpay->configureApiFromGatewaySettings() === null) {
            return [
                'status' => 'razorpay_not_configured',
                'ready' => false,
                'message' => translate('Razorpay_is_not_configured'),
                'account_number_set' => $accountSet,
                'razorpay_error' => null,
            ];
        }

        try {
            $this->client->request('GET', 'contacts', ['count' => 1]);
        } catch (RazorpayXException $e) {
            $status = 'payouts_not_enabled';
            $text = strtolower((string) $e->razorpayDescription);
            if (str_contains($text, 'ip') && str_contains($text, 'not allowed')) {
                $status = 'ip_not_allowed';
            } elseif ($e->httpStatus === 401) {
                $status = 'auth_failed';
            } elseif ($text === '' || str_contains($text, 'timed out') || str_contains($text, 'could not')) {
                $status = 'unreachable';
            }

            return [
                'status' => $status,
                'ready' => false,
                'message' => $e->userMessage,
                'account_number_set' => $accountSet,
                'razorpay_error' => $e->razorpayDescription,
            ];
        }

        if (! $accountSet) {
            return [
                'status' => 'missing_account_number',
                'ready' => false,
                'message' => translate('RazorpayX_account_number_missing'),
                'account_number_set' => false,
                'razorpay_error' => null,
            ];
        }

        return [
            'status' => 'ready',
            'ready' => true,
            'message' => translate('RazorpayX_payouts_ready'),
            'account_number_set' => true,
            'razorpay_error' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{customer_id: string|null, name: string, phone: string, email: string}
     */
    private function resolveRecipient(array $input): array
    {
        $customerId = trim((string) ($input['customer_id'] ?? ''));
        $prefill = $customerId !== '' ? $this->customerPrefill($customerId) : null;

        $name = trim((string) ($input['recipient_name'] ?? ($prefill['name'] ?? '')));
        $phone = $this->normalizePhone((string) ($input['recipient_phone'] ?? ($prefill['phone'] ?? '')));
        $email = trim((string) ($input['recipient_email'] ?? ($prefill['email'] ?? '')));

        if (mb_strlen($name) < 3) {
            throw ValidationException::withMessages(['recipient_name' => translate('Payout_recipient_name_required')]);
        }
        if ($phone === '' && $email === '') {
            throw ValidationException::withMessages(['recipient_phone' => translate('Payout_recipient_contact_required')]);
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['recipient_email' => translate('Payout_recipient_email_invalid')]);
        }

        return [
            'customer_id' => $prefill['id'] ?? ($customerId !== '' ? $customerId : null),
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
        ];
    }

    /**
     * @param  array{customer_id: string|null, name: string, phone: string, email: string}  $recipient
     * @return array<string, mixed>
     */
    private function createPayoutLink(string $accountNumber, array $recipient, float $amount, string $purpose, string $note, string $bookingId): array
    {
        if ($recipient['email'] === '' && $recipient['phone'] === '') {
            throw ValidationException::withMessages(['recipient_phone' => translate('Payout_recipient_contact_required')]);
        }
        if ($recipient['email'] === '') {
            throw ValidationException::withMessages(['recipient_email' => translate('Payout_link_email_required')]);
        }

        $payload = [
            'account_number' => $accountNumber,
            'contact' => array_filter([
                'name' => $recipient['name'],
                'contact' => $recipient['phone'] !== '' ? $recipient['phone'] : null,
                'email' => $recipient['email'],
                'type' => 'customer',
            ]),
            'amount' => (int) round($amount * 100),
            'currency' => 'INR',
            'purpose' => $purpose,
            'description' => $note !== '' ? mb_substr($note, 0, 250) : translate('Payout_link_default_description'),
            'receipt' => substr('po_'.now()->format('ymdHis').'_'.Str::lower(Str::random(6)), 0, 40),
            'send_sms' => $recipient['phone'] !== '',
            'send_email' => true,
            'notes' => array_filter([
                'source' => 'admin_payouts',
                'booking_id' => $bookingId !== '' ? $bookingId : null,
                'customer_id' => $recipient['customer_id'],
            ]),
        ];

        $response = $this->client->request('POST', 'payout-links', $payload);

        return [
            'razorpay_payout_id' => $response['payout_id'] ?? null,
            'razorpay_payout_link_id' => $response['id'] ?? null,
            'razorpay_contact_id' => $response['contact_id'] ?? null,
            'razorpay_fund_account_id' => $response['fund_account_id'] ?? null,
            'mode' => null,
            'destination_label' => translate('Payout_link_waiting_for_customer'),
            'status' => $this->normalizeStatus((string) ($response['status'] ?? RazorpayPayout::STATUS_ISSUED)),
            'short_url' => $response['short_url'] ?? null,
            'utr' => null,
            'failure_reason' => null,
            'payload' => $response,
        ];
    }

    /**
     * @param  array{customer_id: string|null, name: string, phone: string, email: string}  $recipient
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function createDirectPayout(string $accountNumber, string $kind, array $recipient, array $input, float $amount, string $purpose, string $note, string $bookingId): array
    {
        $fundAccount = [
            'contact' => array_filter([
                'name' => $recipient['name'],
                'email' => $recipient['email'] !== '' ? $recipient['email'] : null,
                'contact' => $recipient['phone'] !== '' ? $recipient['phone'] : null,
                'type' => 'customer',
                'reference_id' => $recipient['customer_id'],
            ]),
        ];

        if ($kind === RazorpayPayout::KIND_UPI) {
            $vpa = strtolower(trim((string) ($input['upi_id'] ?? '')));
            if (preg_match('/^[a-z0-9.\-_]{2,256}@[a-z]{2,64}$/', $vpa) !== 1) {
                throw ValidationException::withMessages(['upi_id' => translate('RazorpayX_upi_invalid')]);
            }
            $fundAccount['account_type'] = 'vpa';
            $fundAccount['vpa'] = ['address' => $vpa];
            $mode = 'UPI';
            $destination = $vpa;
        } else {
            $account = preg_replace('/\s+/', '', (string) ($input['bank_account'] ?? '')) ?? '';
            $ifsc = strtoupper(trim((string) ($input['ifsc'] ?? '')));
            $holder = trim((string) ($input['account_holder'] ?? $recipient['name']));
            if (preg_match('/^[0-9]{6,18}$/', $account) !== 1) {
                throw ValidationException::withMessages(['bank_account' => translate('Payout_bank_account_invalid')]);
            }
            if (preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc) !== 1) {
                throw ValidationException::withMessages(['ifsc' => translate('RazorpayX_ifsc_invalid')]);
            }
            $fundAccount['account_type'] = 'bank_account';
            $fundAccount['bank_account'] = [
                'name' => $holder,
                'ifsc' => $ifsc,
                'account_number' => $account,
            ];
            $mode = strtoupper((string) ($input['mode'] ?? 'IMPS'));
            if (! in_array($mode, ['IMPS', 'NEFT', 'RTGS'], true)) {
                $mode = 'IMPS';
            }
            $destination = 'XXXX'.substr($account, -4).' · '.$ifsc;
        }

        $payload = [
            'account_number' => $accountNumber,
            'amount' => (int) round($amount * 100),
            'currency' => 'INR',
            'mode' => $mode,
            'purpose' => $purpose,
            'fund_account' => $fundAccount,
            'queue_if_low_balance' => true,
            'reference_id' => substr('po'.now()->format('ymdHis').Str::lower(Str::random(4)), 0, 40),
            'narration' => 'Customer payout',
            'notes' => array_filter([
                'source' => 'admin_payouts',
                'reason' => $note !== '' ? mb_substr($note, 0, 250) : null,
                'booking_id' => $bookingId !== '' ? $bookingId : null,
                'customer_id' => $recipient['customer_id'],
            ]),
        ];

        $response = $this->client->request('POST', 'payouts', $payload, [
            'X-Payout-Idempotency' => (string) Str::uuid(),
        ]);

        return [
            'razorpay_payout_id' => $response['id'] ?? null,
            'razorpay_payout_link_id' => null,
            'razorpay_contact_id' => $response['fund_account']['contact_id'] ?? ($response['contact_id'] ?? null),
            'razorpay_fund_account_id' => $response['fund_account_id'] ?? null,
            'mode' => $mode,
            'destination_label' => $destination,
            'status' => $this->normalizeStatus((string) ($response['status'] ?? RazorpayPayout::STATUS_PROCESSING)),
            'short_url' => null,
            'utr' => $response['utr'] ?? null,
            'failure_reason' => $response['failure_reason'] ?? ($response['status_details']['description'] ?? null),
            'payload' => $response,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyLinkPayload(RazorpayPayout $payout, array $payload): void
    {
        $payout->status = $this->normalizeStatus((string) ($payload['status'] ?? $payout->status));
        $payout->short_url = $payload['short_url'] ?? $payout->short_url;
        $payout->razorpay_contact_id = $payload['contact_id'] ?? $payout->razorpay_contact_id;
        $payout->razorpay_fund_account_id = $payload['fund_account_id'] ?? $payout->razorpay_fund_account_id;
        $payout->razorpay_payout_id = $payload['payout_id'] ?? $payout->razorpay_payout_id;
        $payout->payload = $payload;
        $payout->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyPayoutPayload(RazorpayPayout $payout, array $payload): void
    {
        $payout->razorpay_payout_id = $payload['id'] ?? $payout->razorpay_payout_id;
        $payout->status = $this->normalizeStatus((string) ($payload['status'] ?? $payout->status));
        $payout->utr = $payload['utr'] ?? $payout->utr;
        $payout->mode = $payload['mode'] ?? $payout->mode;
        $payout->razorpay_fund_account_id = $payload['fund_account_id'] ?? $payout->razorpay_fund_account_id;
        $payout->failure_reason = $payload['failure_reason']
            ?? ($payload['status_details']['description'] ?? $payout->failure_reason);
        $payout->payload = $payload;
        $payout->save();
    }

    private function normalizeStatus(string $status): string
    {
        $status = strtolower(trim($status));
        $map = [
            'issued' => RazorpayPayout::STATUS_ISSUED,
            'pending' => RazorpayPayout::STATUS_PENDING,
            'initiated' => RazorpayPayout::STATUS_PROCESSING,
            'processing' => RazorpayPayout::STATUS_PROCESSING,
            'processed' => RazorpayPayout::STATUS_PROCESSED,
            'failed' => RazorpayPayout::STATUS_FAILED,
            'cancelled' => RazorpayPayout::STATUS_CANCELLED,
            'canceled' => RazorpayPayout::STATUS_CANCELLED,
            'reversed' => RazorpayPayout::STATUS_REVERSED,
            'queued' => RazorpayPayout::STATUS_QUEUED,
            'rejected' => RazorpayPayout::STATUS_FAILED,
            'expired' => RazorpayPayout::STATUS_CANCELLED,
        ];

        return $map[$status] ?? RazorpayPayout::STATUS_PENDING;
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /**
     * @return array<string, int|float>
     */
    private function emptySummary(): array
    {
        return [
            'total' => 0,
            'pending' => 0,
            'processed' => 0,
            'failed' => 0,
            'processed_amount' => 0,
            'pending_amount' => 0,
        ];
    }
}
