<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\RazorpayRefund;
use Modules\PaymentModule\Services\RazorpayCheckoutCompletionService;
use Modules\PaymentModule\Services\RazorpayReceivedPaymentService;
use Modules\PaymentModule\Services\RazorpayRefundService;
use Tests\TestCase;

class RazorpayRefundServiceTest extends TestCase
{
    private RazorpayRefundService $service;

    /** @var array<string, mixed> */
    private array $payment = [];

    /** @var array<string, mixed>|null */
    private ?array $lastRefundPayload = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('payment_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('share_token', 64)->nullable();
            $table->uuid('payment_request_id')->nullable();
            $table->string('payer_type', 16)->nullable();
            $table->uuid('payer_id')->nullable();
            $table->string('payer_name')->nullable();
            $table->string('purpose', 32)->default('booking');
            $table->decimal('amount', 24, 2)->default(0);
            $table->decimal('refunded_amount', 24, 2)->default(0);
            $table->string('currency_code', 8)->default('INR');
            $table->string('status', 16)->default('paid');
            $table->string('razorpay_order_id')->nullable();
            $table->string('razorpay_payment_id')->nullable();
            $table->string('razorpay_refund_id')->nullable();
            $table->uuid('context_id')->nullable();
            $table->uuid('applied_booking_id')->nullable();
            $table->timestamps();
        });

        Schema::create('razorpay_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('razorpay_payment_id');
            $table->string('razorpay_refund_id')->nullable();
            $table->string('razorpay_order_id')->nullable();
            $table->decimal('amount', 24, 2);
            $table->string('currency_code', 8)->default('INR');
            $table->string('status', 24)->default('pending');
            $table->string('speed', 16)->default('normal');
            $table->text('note')->nullable();
            $table->uuid('payment_link_id')->nullable();
            $table->uuid('booking_id')->nullable();
            $table->uuid('ledger_transaction_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->uuid('customer_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        $this->payment = [
            'id' => 'pay_refund_1',
            'order_id' => 'order_refund_1',
            'amount' => 25000,
            'amount_refunded' => 0,
            'currency' => 'INR',
            'status' => 'captured',
            'captured' => true,
            'method' => 'upi',
            'created_at' => 1767000000,
            'notes' => [],
        ];

        $received = new RazorpayReceivedPaymentService(
            new RazorpayCheckoutCompletionService(),
            fn () => []
        );

        $this->service = new RazorpayRefundService(
            new RazorpayCheckoutCompletionService(),
            $received,
            fn () => $this->payment,
            function (string $paymentId, array $payload) {
                $this->lastRefundPayload = $payload;

                return [
                    'id' => 'rfnd_test_1',
                    'payment_id' => $paymentId,
                    'amount' => $payload['amount'],
                    'currency' => 'INR',
                    'status' => 'processed',
                    'speed_processed' => $payload['speed'],
                ];
            }
        );
    }

    public function test_full_refund_marks_payment_link_refunded(): void
    {
        $link = PaymentLink::query()->create([
            'share_token' => 'token',
            'payer_name' => 'Asha',
            'purpose' => PaymentLink::PURPOSE_BOOKING,
            'amount' => 250,
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_payment_id' => 'pay_refund_1',
            'razorpay_order_id' => 'order_refund_1',
        ]);

        $result = $this->service->issue('pay_refund_1', 250, 'Cancelled booking', 'normal', null);

        $this->assertSame('rfnd_test_1', $result['refund']->razorpay_refund_id);
        $this->assertSame(25000, $this->lastRefundPayload['amount']);
        $this->assertSame(PaymentLink::STATUS_REFUNDED, $link->fresh()->status);
        $this->assertSame(250.0, (float) $link->fresh()->refunded_amount);
        $this->assertSame(1, RazorpayRefund::query()->count());
    }

    public function test_partial_refund_keeps_link_paid(): void
    {
        $link = PaymentLink::query()->create([
            'share_token' => 'token',
            'payer_name' => 'Asha',
            'purpose' => PaymentLink::PURPOSE_BOOKING,
            'amount' => 250,
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_payment_id' => 'pay_refund_1',
            'razorpay_order_id' => 'order_refund_1',
        ]);

        $this->service->issue('pay_refund_1', 100, '', 'normal', null);

        $this->assertSame(PaymentLink::STATUS_PAID, $link->fresh()->status);
        $this->assertSame(100.0, (float) $link->fresh()->refunded_amount);
        $this->assertTrue($link->fresh()->canRefund());
    }

    public function test_rejects_amount_above_remaining_refundable(): void
    {
        $this->payment['amount_refunded'] = 20000;

        $this->expectException(ValidationException::class);
        $this->service->issue('pay_refund_1', 60, '', 'normal', null);
    }

    public function test_rejects_uncaptured_payment(): void
    {
        $this->payment['status'] = 'authorized';
        $this->payment['captured'] = false;

        $this->expectException(ValidationException::class);
        $this->service->issue('pay_refund_1', 250, '', 'normal', null);
    }

    public function test_webhook_updates_refund_status(): void
    {
        RazorpayRefund::query()->create([
            'razorpay_payment_id' => 'pay_refund_1',
            'razorpay_refund_id' => 'rfnd_test_1',
            'amount' => 250,
            'status' => RazorpayRefund::STATUS_PENDING,
        ]);

        $result = $this->service->handleWebhook([
            'event' => 'refund.processed',
            'payload' => [
                'refund' => [
                    'entity' => [
                        'id' => 'rfnd_test_1',
                        'payment_id' => 'pay_refund_1',
                        'amount' => 25000,
                        'status' => 'processed',
                    ],
                ],
            ],
        ]);

        $this->assertSame('refund_processed', $result['status']);
        $this->assertSame(RazorpayRefund::STATUS_PROCESSED, RazorpayRefund::query()->first()->status);
    }

    public function test_full_refund_hides_payment_link_refund_button(): void
    {
        $link = PaymentLink::query()->create([
            'share_token' => 'token',
            'payer_name' => 'Asha',
            'purpose' => PaymentLink::PURPOSE_BOOKING,
            'amount' => 250,
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_payment_id' => 'pay_refund_1',
            'razorpay_order_id' => 'order_refund_1',
        ]);

        $this->service->issue('pay_refund_1', 250, 'Cancelled booking', 'normal', null);

        $this->assertFalse($link->fresh()->canRefund());
    }
}
