<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Services\RazorpayCheckoutCompletionService;
use Modules\PaymentModule\Services\RazorpayReceivedPaymentService;
use Tests\TestCase;

class RazorpayReceivedPaymentServiceTest extends TestCase
{
    private RazorpayReceivedPaymentService $service;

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
            $table->decimal('amount', 24, 2);
            $table->string('status', 24)->default('pending');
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

        $this->service = new RazorpayReceivedPaymentService(
            new RazorpayCheckoutCompletionService(),
            fn () => []
        );
    }

    public function test_normalize_and_classify_app_and_link_payments(): void
    {
        PaymentLink::query()->create([
            'share_token' => 'token',
            'payer_name' => 'Asha',
            'payer_phone' => '+919999999999',
            'purpose' => PaymentLink::PURPOSE_BOOKING,
            'amount' => 250,
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_payment_id' => 'pay_link_1',
            'razorpay_order_id' => 'order_link_1',
        ]);

        DB::table('payment_requests')->insert([
            'id' => '22222222-2222-2222-2222-222222222222',
            'payment_amount' => 110,
            'transaction_id' => 'pay_app_1',
            'payment_method' => 'razor_pay',
            'is_paid' => 1,
            'attribute' => 'booking',
            'attribute_id' => '100027',
            'payer_information' => json_encode(['name' => 'Ravi', 'phone' => '+918888888888', 'email' => 'ravi@example.com']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('bookings')->insert([
            'id' => '33333333-3333-3333-3333-333333333333',
            'readable_id' => '100027',
            'transaction_id' => 'pay_app_1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = $this->service->enrich([
            [
                'id' => 'pay_link_1',
                'order_id' => 'order_link_1',
                'amount' => 25000,
                'currency' => 'INR',
                'status' => 'captured',
                'captured' => true,
                'method' => 'upi',
                'vpa' => 'asha@okaxis',
                'email' => 'asha@example.com',
                'contact' => '+919999999999',
                'created_at' => 1767000000,
                'notes' => ['payment_request_id' => 'link-request'],
            ],
            [
                'id' => 'pay_app_1',
                'order_id' => 'order_app_1',
                'amount' => 11000,
                'currency' => 'INR',
                'status' => 'captured',
                'captured' => true,
                'method' => 'upi',
                'vpa' => 'ravi@okhdfc',
                'email' => 'ravi@example.com',
                'contact' => '+918888888888',
                'created_at' => 1767000100,
                'notes' => ['payment_request_id' => '22222222-2222-2222-2222-222222222222'],
            ],
            [
                'id' => 'pay_fail_1',
                'order_id' => 'order_fail_1',
                'amount' => 1000,
                'status' => 'failed',
                'method' => 'netbanking',
                'created_at' => 1767000200,
                'notes' => [],
            ],
        ]);

        $this->assertSame('payment_link', $rows[0]['source']);
        $this->assertSame('pay_link_1', $rows[0]['payment_id']);
        $this->assertSame('UPI · asha@okaxis', $rows[0]['instrument']);
        $this->assertSame('app', $rows[1]['source']);
        $this->assertSame('Booking #100027', $rows[1]['record_label']);
        $this->assertNotEmpty($rows[1]['record_url']);
        $this->assertSame(110.0, $rows[1]['amount']);
        $this->assertTrue($rows[0]['can_refund']);
        $this->assertSame(250.0, $rows[0]['refundable_amount']);
        $this->assertFalse($rows[2]['can_refund']);

        $received = $this->service->filter($rows, '', 'received', 'all');
        $this->assertCount(2, $received);

        $appOnly = $this->service->filter($rows, '100027', 'all', 'app');
        $this->assertCount(1, $appOnly);
        $this->assertSame('pay_app_1', $appOnly[0]['payment_id']);

        $upiOnly = $this->service->filter($rows, '', 'all', 'all', 'upi');
        $this->assertCount(2, $upiOnly);

        $from = 1767000050;
        $dated = $this->service->filter($rows, '', 'all', 'all', 'all', $from, null);
        $this->assertCount(2, $dated);
        $this->assertSame('pay_app_1', $dated[0]['payment_id']);
    }

    public function test_last_month_range_uses_previous_calendar_month(): void
    {
        config(['app.timezone' => 'UTC']);
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-30 10:00:00', 'UTC'));

        $range = $this->service->resolveRange(['period' => 'last_month']);

        $this->assertSame('last_month', $range['period']);
        $this->assertSame('2026-11-01', $range['date_from']);
        $this->assertSame('2026-11-30', $range['date_to']);

        \Carbon\Carbon::setTestNow();
    }

    public function test_linked_record_shows_booking_lead_or_provider(): void
    {
        DB::table('bookings')->insert([
            'id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'readable_id' => '100088',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('leads')->insert([
            'id' => 85,
            'name' => 'Rukhsana Dar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('providers')->insert([
            'id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'company_name' => 'Sopore Appliance Repair',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        PaymentLink::query()->create([
            'share_token' => 'booking-token',
            'payment_request_id' => '11111111-1111-1111-1111-111111111111',
            'payer_name' => 'Asha',
            'purpose' => PaymentLink::PURPOSE_BOOKING,
            'amount' => 250,
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_payment_id' => 'pay_booking_link',
            'razorpay_order_id' => 'order_booking_link',
            'context_type' => 'booking',
            'context_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        ]);
        PaymentLink::query()->create([
            'share_token' => 'lead-token',
            'payment_request_id' => '33333333-3333-3333-3333-333333333333',
            'payer_name' => 'Rukhsana Dar',
            'purpose' => PaymentLink::PURPOSE_LEAD,
            'amount' => 100,
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_payment_id' => 'pay_lead_link',
            'razorpay_order_id' => 'order_lead_link',
            'context_type' => 'lead',
            'context_id' => '85',
        ]);
        PaymentLink::query()->create([
            'share_token' => 'provider-token',
            'payment_request_id' => '44444444-4444-4444-4444-444444444444',
            'payer_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'payer_name' => 'Sopore Appliance Repair',
            'purpose' => PaymentLink::PURPOSE_PROVIDER,
            'amount' => 500,
            'status' => PaymentLink::STATUS_PAID,
            'razorpay_payment_id' => 'pay_provider_link',
            'razorpay_order_id' => 'order_provider_link',
            'context_type' => 'provider',
            'context_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        ]);

        $rows = $this->service->enrich([
            [
                'id' => 'pay_booking_link',
                'order_id' => 'order_booking_link',
                'amount' => 25000,
                'status' => 'captured',
                'captured' => true,
                'created_at' => 1767000000,
                'notes' => ['payment_request_id' => '11111111-1111-1111-1111-111111111111'],
            ],
            [
                'id' => 'pay_lead_link',
                'order_id' => 'order_lead_link',
                'amount' => 10000,
                'status' => 'captured',
                'captured' => true,
                'created_at' => 1767000100,
                'notes' => ['payment_request_id' => '33333333-3333-3333-3333-333333333333'],
            ],
            [
                'id' => 'pay_provider_link',
                'order_id' => 'order_provider_link',
                'amount' => 50000,
                'status' => 'captured',
                'captured' => true,
                'created_at' => 1767000200,
                'notes' => ['payment_request_id' => '44444444-4444-4444-4444-444444444444'],
            ],
        ]);

        $this->assertSame('Booking #100088', $rows[0]['record_label']);
        $this->assertSame('Lead #85 Rukhsana Dar', $rows[1]['record_label']);
        $this->assertSame('Provider: Sopore Appliance Repair', $rows[2]['record_label']);
    }

    public function test_current_balance_converts_paise_to_rupees(): void
    {
        $service = new RazorpayReceivedPaymentService(
            new RazorpayCheckoutCompletionService(),
            fn () => [],
            fn () => 98
        );

        $balance = $service->currentBalance();

        $this->assertSame(0.98, $balance['amount']);
        $this->assertNull($balance['error']);
    }

    public function test_pending_local_refund_hides_refund_button_and_shows_status(): void
    {
        \Modules\PaymentModule\Entities\RazorpayRefund::query()->create([
            'razorpay_payment_id' => 'pay_pending_refund',
            'razorpay_refund_id' => 'rfnd_pending_1',
            'amount' => 100,
            'status' => 'pending',
        ]);

        $rows = $this->service->enrich([
            [
                'id' => 'pay_pending_refund',
                'order_id' => 'order_pending_refund',
                'amount' => 10000,
                'amount_refunded' => 0,
                'status' => 'captured',
                'captured' => true,
                'created_at' => 1767000000,
                'notes' => [],
            ],
        ]);

        $this->assertSame('refund_pending', $rows[0]['display_status']);
        $this->assertSame('pending', $rows[0]['refund_status']);
        $this->assertFalse($rows[0]['can_refund']);
        $this->assertSame(0.0, $rows[0]['refundable_amount']);
        $this->assertCount(1, $this->service->filter($rows, '', 'refunded', 'all'));
        $this->assertCount(0, $this->service->filter($rows, '', 'received', 'all'));
    }
}
