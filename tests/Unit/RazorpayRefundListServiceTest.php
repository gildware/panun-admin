<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Services\RazorpayCheckoutCompletionService;
use Modules\PaymentModule\Services\RazorpayReceivedPaymentService;
use Modules\PaymentModule\Services\RazorpayRefundListService;
use Tests\TestCase;

class RazorpayRefundListServiceTest extends TestCase
{
    private RazorpayRefundListService $service;

    /** @var list<array<string, mixed>> */
    private array $refunds = [];

    /** @var array<string, array<string, mixed>> */
    private array $payments = [];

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
            $table->string('payer_phone', 32)->nullable();
            $table->string('payer_email')->nullable();
            $table->string('purpose', 32)->default('booking');
            $table->decimal('amount', 24, 2)->default(0);
            $table->string('currency_code', 8)->default('INR');
            $table->string('status', 16)->default('paid');
            $table->string('razorpay_order_id')->nullable();
            $table->string('razorpay_payment_id')->nullable();
            $table->string('context_type', 32)->nullable();
            $table->string('context_id')->nullable();
            $table->uuid('applied_booking_id')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('payment_amount', 24, 2)->default(0);
            $table->string('transaction_id')->nullable();
            $table->string('payment_method')->nullable();
            $table->boolean('is_paid')->default(0);
            $table->string('attribute')->nullable();
            $table->string('attribute_id')->nullable();
            $table->text('payer_information')->nullable();
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('company_name')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->uuid('customer_id')->nullable();
            $table->softDeletes();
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
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        $this->refunds = [
            [
                'id' => 'rfnd_pending_1',
                'payment_id' => 'pay_pending_1',
                'amount' => 10000,
                'currency' => 'INR',
                'status' => 'pending',
                'speed_requested' => 'normal',
                'created_at' => 1767000300,
                'notes' => ['reason' => 'Customer cancelled'],
            ],
            [
                'id' => 'rfnd_processed_1',
                'payment_id' => 'pay_processed_1',
                'amount' => 100,
                'currency' => 'INR',
                'status' => 'processed',
                'speed_requested' => 'optimum',
                'speed_processed' => 'normal',
                'created_at' => 1767000200,
                'acquirer_data' => ['arn' => 'ARN123'],
                'notes' => [],
            ],
            [
                'id' => 'rfnd_failed_1',
                'payment_id' => 'pay_failed_1',
                'amount' => 5000,
                'currency' => 'INR',
                'status' => 'failed',
                'speed_processed' => 'optimum',
                'created_at' => 1767000100,
                'notes' => [],
            ],
        ];

        $this->payments = [
            'pay_pending_1' => [
                'id' => 'pay_pending_1',
                'order_id' => 'order_pending_1',
                'amount' => 10000,
                'status' => 'captured',
                'captured' => true,
                'email' => 'pending@example.com',
                'contact' => '+919111111111',
                'created_at' => 1767000000,
                'notes' => [],
            ],
            'pay_processed_1' => [
                'id' => 'pay_processed_1',
                'order_id' => 'order_processed_1',
                'amount' => 100,
                'amount_refunded' => 100,
                'status' => 'refunded',
                'captured' => true,
                'email' => 'kamran@example.com',
                'contact' => '+919876543210',
                'created_at' => 1767000000,
                'notes' => ['payment_link_id' => ''],
            ],
            'pay_failed_1' => [
                'id' => 'pay_failed_1',
                'order_id' => 'order_failed_1',
                'amount' => 5000,
                'status' => 'captured',
                'captured' => true,
                'email' => 'failed@example.com',
                'contact' => '+919222222222',
                'created_at' => 1767000000,
                'notes' => [],
            ],
        ];

        PaymentLink::query()->create([
            'share_token' => 'refund-token',
            'payer_name' => 'Kamran',
            'payer_phone' => '+919876543210',
            'purpose' => PaymentLink::PURPOSE_LEAD,
            'amount' => 1,
            'status' => PaymentLink::STATUS_REFUNDED,
            'razorpay_payment_id' => 'pay_processed_1',
            'razorpay_order_id' => 'order_processed_1',
            'context_type' => 'lead',
            'context_id' => '160',
        ]);

        DB::table('leads')->insert([
            'id' => 160,
            'name' => 'Kamran',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $received = new RazorpayReceivedPaymentService(
            new RazorpayCheckoutCompletionService(),
            fn () => []
        );

        $this->service = new RazorpayRefundListService(
            new RazorpayCheckoutCompletionService(),
            $received,
            fn () => $this->refunds,
            fn (string $paymentId) => $this->payments[$paymentId] ?? ['id' => $paymentId]
        );
    }

    public function test_list_shows_pending_processed_and_failed_refund_statuses(): void
    {
        $result = $this->service->list(['status' => 'all']);

        $this->assertSame(3, $result['summary']['total']);
        $this->assertSame(1, $result['summary']['pending']);
        $this->assertSame(1, $result['summary']['processed']);
        $this->assertSame(1, $result['summary']['failed']);
        $this->assertSame(1.0, $result['summary']['processed_amount']);

        $rows = $result['refunds']->getCollection()->keyBy('refund_id');
        $this->assertSame('pending', $rows['rfnd_pending_1']['status']);
        $this->assertSame(translate('Refund_pending'), $rows['rfnd_pending_1']['status_label']);
        $this->assertSame('processed', $rows['rfnd_processed_1']['status']);
        $this->assertSame(translate('Refund_processed'), $rows['rfnd_processed_1']['status_label']);
        $this->assertSame('failed', $rows['rfnd_failed_1']['status']);
        $this->assertSame(translate('Refund_failed'), $rows['rfnd_failed_1']['status_label']);
        $this->assertSame('Lead #160 Kamran', $rows['rfnd_processed_1']['record_label']);
        $this->assertSame('ARN123', $rows['rfnd_processed_1']['arn']);
        $this->assertSame('credit_pending', $rows['rfnd_processed_1']['transfer_status']);
        $this->assertSame(translate('Credit_pending'), $rows['rfnd_processed_1']['transfer_label']);
        $this->assertStringContainsString('ARN123', $rows['rfnd_processed_1']['transfer_remark']);
        $this->assertStringContainsString('5-7 working days', $rows['rfnd_processed_1']['transfer_remark']);
        $this->assertStringContainsString('Money is still with Razorpay', $rows['rfnd_pending_1']['transfer_remark']);
        $this->assertStringContainsString('Money was not transferred', $rows['rfnd_failed_1']['transfer_remark']);
        $this->assertSame(translate('Normal_refund_5_7_days'), $rows['rfnd_processed_1']['speed_label']);
        $this->assertSame('pending', $rows['rfnd_pending_1']['transfer_status']);
        $this->assertSame(translate('Waiting_for_Razorpay'), $rows['rfnd_pending_1']['transfer_label']);
        $this->assertSame('failed', $rows['rfnd_failed_1']['transfer_status']);
        $this->assertSame('Customer cancelled', $rows['rfnd_pending_1']['note']);
    }

    public function test_status_filter_returns_only_matching_refunds(): void
    {
        $pending = $this->service->list(['status' => 'pending']);
        $this->assertCount(1, $pending['refunds']);
        $this->assertSame('rfnd_pending_1', $pending['refunds'][0]['refund_id']);

        $processed = $this->service->list(['status' => 'processed']);
        $this->assertCount(1, $processed['refunds']);
        $this->assertSame('rfnd_processed_1', $processed['refunds'][0]['refund_id']);

        $failed = $this->service->list(['status' => 'failed']);
        $this->assertCount(1, $failed['refunds']);
        $this->assertSame('rfnd_failed_1', $failed['refunds'][0]['refund_id']);
    }

    public function test_search_finds_refund_by_id_or_lead(): void
    {
        $byRefund = $this->service->list(['search' => 'rfnd_processed_1']);
        $this->assertCount(1, $byRefund['refunds']);
        $this->assertSame('pay_processed_1', $byRefund['refunds'][0]['payment_id']);

        $byLead = $this->service->list(['search' => 'Lead #160']);
        $this->assertCount(1, $byLead['refunds']);
        $this->assertSame('rfnd_processed_1', $byLead['refunds'][0]['refund_id']);
    }
}
