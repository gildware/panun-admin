<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\PaymentModule\Services\PaymentLinkService;
use Modules\PaymentModule\Services\PaymentRequestFulfillmentService;
use Tests\TestCase;

class PaymentLinkServiceTest extends TestCase
{
    private PaymentLinkService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('payment_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('share_token', 64)->unique();
            $table->uuid('payment_request_id')->unique();
            $table->string('payer_type', 16);
            $table->uuid('payer_id');
            $table->string('payer_name')->nullable();
            $table->string('payer_phone', 32)->nullable();
            $table->string('payer_email')->nullable();
            $table->string('purpose', 32)->default('customer');
            $table->decimal('amount', 24, 2);
            $table->string('currency_code', 8)->default('INR');
            $table->text('note')->nullable();
            $table->string('status', 16)->default('pending');
            $table->uuid('created_by')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->uuid('cancelled_by')->nullable();
            $table->string('razorpay_order_id')->nullable();
            $table->string('razorpay_payment_link_id')->nullable();
            $table->string('razorpay_short_url')->nullable();
            $table->string('razorpay_payment_id')->nullable();
            $table->uuid('ledger_transaction_id')->nullable();
            $table->string('context_type', 32)->nullable();
            $table->string('context_id', 64)->nullable();
            $table->uuid('applied_booking_id')->nullable();
            $table->uuid('booking_partial_payment_id')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('payer_id')->nullable();
            $table->decimal('payment_amount', 24, 2)->default(0);
            $table->string('success_hook')->nullable();
            $table->string('transaction_id')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->string('attribute')->nullable();
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        $this->service = app(PaymentLinkService::class);
    }

    public function test_pending_link_expires_after_expiry_time(): void
    {
        $link = $this->makeLink([
            'expires_at' => now()->subMinute(),
        ]);

        $fresh = $this->service->refreshStatus($link);

        $this->assertSame(PaymentLink::STATUS_EXPIRED, $fresh->status);
    }

    public function test_share_url_uses_razorpay_hosted_link_when_pending(): void
    {
        $link = $this->makeLink([
            'razorpay_short_url' => 'https://rzp.io/rzp/testhosted',
        ]);

        $this->assertSame('https://rzp.io/rzp/testhosted', $link->shareUrl());
        $this->assertStringContainsString('/pay/'.$link->share_token, $link->publicPayUrl());
    }

    public function test_share_url_falls_back_to_public_pay_page_after_payment(): void
    {
        $link = $this->makeLink([
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_short_url' => 'https://rzp.io/rzp/testhosted',
        ]);

        $this->assertSame($link->publicPayUrl(), $link->shareUrl());
    }

    public function test_share_token_allows_pending_unexpired_link(): void
    {
        $link = $this->makeLink();
        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);

        $allowed = $this->service->requestCanAccess(
            Request::create('/pay/'.$link->share_token.'/create-order', 'POST', [
                'share_token' => $link->share_token,
            ]),
            $paymentRequest
        );

        $this->assertTrue($allowed);
    }

    public function test_wrong_share_token_is_rejected(): void
    {
        $link = $this->makeLink();
        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);

        $allowed = $this->service->requestCanAccess(
            Request::create('/pay/'.$link->share_token.'/create-order', 'POST', [
                'share_token' => 'wrong-token',
            ]),
            $paymentRequest
        );

        $this->assertFalse($allowed);
    }

    public function test_cancelled_link_cannot_be_paid(): void
    {
        $link = $this->makeLink();
        $this->service->cancel($link, 'staff-1');
        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);

        $allowed = $this->service->requestCanAccess(
            Request::create('/pay', 'POST', ['share_token' => $link->share_token]),
            $paymentRequest
        );

        $this->assertFalse($allowed);
        $this->assertSame(PaymentLink::STATUS_CANCELLED, $link->fresh()->status);
        $this->assertFalse($link->fresh()->canDelete());
    }

    public function test_paid_link_cannot_be_deleted(): void
    {
        $link = $this->makeLink([
            'status' => PaymentLink::STATUS_PAID,
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->service->cancel($link, 'staff-1');
    }

    public function test_mark_paid_updates_link_and_fulfillment(): void
    {
        $link = $this->makeLink();
        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);
        $paymentRequest->transaction_id = 'pay_test_123';
        $paymentRequest->save();

        $this->service->markPaidFromPaymentRequest($paymentRequest);

        $freshLink = $link->fresh();
        $this->assertSame(PaymentLink::STATUS_PAID, $freshLink->status);
        $this->assertSame('pay_test_123', $freshLink->razorpay_payment_id);
        $this->assertNotNull($freshLink->paid_at);

        $this->assertTrue(app(PaymentRequestFulfillmentService::class)->isComplete($paymentRequest->fresh()));
    }

    public function test_display_fields_are_not_written_when_saving_payment_link(): void
    {
        $link = $this->makeLink();
        $link->context_label = 'PK07DEC26007';
        $link->context_url = 'https://example.test/admin/booking/details/abc';
        $link->applied_booking_label = 'PK07DEC26007';
        $link->refund_status_label = 'Refunded';
        $link->note = 'Send WhatsApp';
        $link->save();

        $fresh = $link->fresh();
        $this->assertSame('Send WhatsApp', $fresh->note);
        $this->assertFalse(Schema::hasColumn('payment_links', 'context_label'));
        $this->assertFalse(Schema::hasColumn('payment_links', 'context_url'));
        $this->assertSame('PK07DEC26007', $link->context_label);
    }

    public function test_mark_paid_is_idempotent(): void
    {
        $link = $this->makeLink();
        $paymentRequest = PaymentRequest::query()->find($link->payment_request_id);
        $paymentRequest->transaction_id = 'pay_test_456';
        $paymentRequest->save();

        $this->service->markPaidFromPaymentRequest($paymentRequest);
        $paidAt = $link->fresh()->paid_at;

        $this->service->markPaidFromPaymentRequest($paymentRequest->fresh());

        $this->assertSame(PaymentLink::STATUS_PAID, $link->fresh()->status);
        $this->assertEquals($paidAt?->timestamp, $link->fresh()->paid_at?->timestamp);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeLink(array $overrides = []): PaymentLink
    {
        $paymentRequest = new PaymentRequest();
        $paymentRequest->payer_id = 'customer-1';
        $paymentRequest->payment_amount = 250;
        $paymentRequest->success_hook = 'staff_payment_link_success';
        $paymentRequest->attribute = 'payment_link';
        $paymentRequest->is_paid = 0;
        $paymentRequest->save();

        return PaymentLink::query()->create(array_merge([
            'share_token' => 'sharetoken'.substr(md5((string) $paymentRequest->id), 0, 12),
            'payment_request_id' => $paymentRequest->id,
            'payer_type' => PaymentLink::PAYER_CUSTOMER,
            'payer_id' => '11111111-1111-1111-1111-111111111111',
            'payer_name' => 'Test Customer',
            'payer_phone' => '9999999999',
            'amount' => 250,
            'currency_code' => 'INR',
            'status' => PaymentLink::STATUS_PENDING,
            'created_by' => '22222222-2222-2222-2222-222222222222',
            'expires_at' => now()->addDays(7),
        ], $overrides));
    }
}
