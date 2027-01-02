<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\PaymentModule\Entities\RazorpayPayout;
use Modules\PaymentModule\Services\RazorpayCheckoutCompletionService;
use Modules\PaymentModule\Services\RazorpayPayoutService;
use Modules\PaymentModule\Services\RazorpayXClient;
use Tests\TestCase;

class RazorpayPayoutServiceTest extends TestCase
{
    private RazorpayPayoutService $service;

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private array $calls = [];

    private bool $payoutsEnabled = false;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Cache::flush();

        Schema::create('addon_settings', function (Blueprint $table) {
            $table->uuid('id')->nullable();
            $table->string('key_name');
            $table->json('live_values')->nullable();
            $table->json('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->nullable();
            $table->tinyInteger('is_active')->default(1);
            $table->timestamps();
        });

        DB::table('addon_settings')->insert([
            'id' => '11111111-1111-1111-1111-111111111111',
            'key_name' => 'razor_pay',
            'live_values' => json_encode(['api_key' => 'rzp_test_key', 'api_secret' => 'secret']),
            'test_values' => json_encode(['api_key' => 'rzp_test_key', 'api_secret' => 'secret']),
            'settings_type' => 'payment_config',
            'mode' => 'live',
            'is_active' => 1,
        ]);

        Schema::create('razorpay_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 24);
            $table->string('razorpay_payout_id')->nullable();
            $table->string('razorpay_payout_link_id')->nullable();
            $table->string('razorpay_contact_id')->nullable();
            $table->string('razorpay_fund_account_id')->nullable();
            $table->uuid('customer_id')->nullable();
            $table->uuid('booking_id')->nullable();
            $table->string('recipient_name');
            $table->string('recipient_phone', 32)->nullable();
            $table->string('recipient_email')->nullable();
            $table->decimal('amount', 24, 2);
            $table->string('currency_code', 8)->default('INR');
            $table->string('purpose', 32)->default('refund');
            $table->string('mode', 16)->nullable();
            $table->string('destination_label')->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('short_url')->nullable();
            $table->string('utr')->nullable();
            $table->text('note')->nullable();
            $table->text('failure_reason')->nullable();
            $table->uuid('created_by')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();
        });

        $checkout = new RazorpayCheckoutCompletionService();

        $client = new RazorpayXClient($checkout, function (string $method, string $path, array $body = []) {
            $this->calls[] = [$method, $path, $body];

            if ($path === 'contacts') {
                if (! $this->payoutsEnabled) {
                    return [
                        'error' => [
                            'description' => 'This transaction is prohibited. Contact Support for help.',
                        ],
                        '_http_status' => 400,
                    ];
                }

                return ['entity' => 'collection', 'count' => 0, 'items' => []];
            }

            if ($path === 'payout-links' && strtoupper($method) === 'POST') {
                return [
                    'id' => 'poutlk_test_1',
                    'status' => 'issued',
                    'short_url' => 'https://rzp.io/i/test',
                    'contact_id' => 'cont_test_1',
                ];
            }

            return ['error' => ['description' => 'Unexpected path '.$path], '_http_status' => 400];
        });

        $this->service = new RazorpayPayoutService($client, $checkout);
    }

    public function test_capability_explains_when_payouts_are_not_enabled(): void
    {
        $capability = $this->service->capability(true);

        $this->assertFalse($capability['ready']);
        $this->assertSame('payouts_not_enabled', $capability['status']);
        $this->assertSame(translate('RazorpayX_payouts_not_enabled'), $capability['message']);
        $this->assertSame('This transaction is prohibited. Contact Support for help.', $capability['razorpay_error']);
    }

    public function test_send_is_blocked_until_payouts_are_enabled(): void
    {
        $this->service->saveAccountNumber('2323230000000001');

        try {
            $this->service->send([
                'kind' => RazorpayPayout::KIND_LINK,
                'recipient_name' => 'Asha Khan',
                'recipient_phone' => '9876543210',
                'recipient_email' => 'asha@example.com',
                'amount' => 250,
            ]);
            $this->fail('Expected payouts to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame(translate('RazorpayX_payouts_not_enabled'), $e->errors()['payout'][0]);
        }

        $this->assertSame(0, RazorpayPayout::query()->count());
    }

    public function test_payout_link_is_created_when_razorpayx_is_ready(): void
    {
        $this->payoutsEnabled = true;
        $this->service->saveAccountNumber('2323230000000001');

        $payout = $this->service->send([
            'kind' => RazorpayPayout::KIND_LINK,
            'recipient_name' => 'Asha Khan',
            'recipient_phone' => '9876543210',
            'recipient_email' => 'asha@example.com',
            'amount' => 250,
            'note' => 'Cash booking refund',
        ], 'admin-1');

        $this->assertSame('poutlk_test_1', $payout->razorpay_payout_link_id);
        $this->assertSame('issued', $payout->status);
        $this->assertSame('https://rzp.io/i/test', $payout->short_url);
        $this->assertSame(250.0, (float) $payout->amount);

        $createCall = collect($this->calls)->first(fn ($call) => $call[1] === 'payout-links');
        $this->assertNotNull($createCall);
        $this->assertSame(25000, $createCall[2]['amount']);
        $this->assertSame('2323230000000001', $createCall[2]['account_number']);
    }

    public function test_webhook_marks_payout_processed(): void
    {
        $payout = RazorpayPayout::query()->create([
            'kind' => RazorpayPayout::KIND_UPI,
            'razorpay_payout_id' => 'pout_test_1',
            'recipient_name' => 'Asha Khan',
            'amount' => 100,
            'status' => RazorpayPayout::STATUS_PROCESSING,
        ]);

        $result = $this->service->handleWebhook([
            'event' => 'payout.processed',
            'payload' => [
                'payout' => [
                    'entity' => [
                        'id' => 'pout_test_1',
                        'status' => 'processed',
                        'utr' => 'UTR123',
                    ],
                ],
            ],
        ]);

        $this->assertSame('payout_processed', $result['status']);
        $this->assertSame('processed', $payout->fresh()->status);
        $this->assertSame('UTR123', $payout->fresh()->utr);
    }
}
