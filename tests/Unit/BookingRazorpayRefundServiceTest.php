<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\BookingModule\Entities\Booking;
use Modules\PaymentModule\Entities\RazorpayRefund;
use Modules\PaymentModule\Services\BookingRazorpayRefundService;
use Modules\PaymentModule\Services\RazorpayCheckoutCompletionService;
use Modules\PaymentModule\Services\RazorpayReceivedPaymentService;
use Modules\PaymentModule\Services\RazorpayRefundService;
use Tests\TestCase;

class BookingRazorpayRefundServiceTest extends TestCase
{
    private BookingRazorpayRefundService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->boolean('after_visit_cancel')->default(false);
            $table->string('settlement_outcome')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('booking_partial_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('booking_id');
            $table->string('paid_with')->nullable();
            $table->string('transaction_id')->nullable();
            $table->decimal('paid_amount', 24, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('booking_id')->nullable();
            $table->string('type')->nullable();
            $table->string('reason')->nullable();
            $table->string('transaction_id')->nullable();
            $table->decimal('amount', 24, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('payment_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('purpose', 32)->default('booking');
            $table->decimal('amount', 24, 2)->default(0);
            $table->string('status', 16)->default('paid');
            $table->string('razorpay_payment_id')->nullable();
            $table->uuid('context_id')->nullable();
            $table->uuid('applied_booking_id')->nullable();
            $table->uuid('payment_request_id')->nullable();
            $table->timestamps();
        });
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('transaction_id')->nullable();
            $table->decimal('payment_amount', 24, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->string('attribute_id', 64)->nullable();
            $table->string('attribute')->nullable();
            $table->longText('additional_data')->nullable();
            $table->timestamps();
        });
        Schema::create('razorpay_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('razorpay_payment_id');
            $table->decimal('amount', 24, 2);
            $table->string('status', 24)->default('pending');
            $table->timestamps();
        });

        $refunds = new RazorpayRefundService(
            new RazorpayCheckoutCompletionService(),
            new RazorpayReceivedPaymentService(new RazorpayCheckoutCompletionService(), fn () => [])
        );
        $this->service = new BookingRazorpayRefundService($refunds);
    }

    public function test_finds_razorpay_payment_from_partial_and_subtracts_existing_refunds(): void
    {
        $bookingId = (string) Str::uuid();
        DB::table('bookings')->insert([
            'id' => $bookingId,
            'readable_id' => 'PKTEST1',
            'booking_status' => 'canceled',
            'is_paid' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $booking = Booking::query()->findOrFail($bookingId);
        DB::table('booking_partial_payments')->insert([
            'id' => (string) Str::uuid(),
            'booking_id' => $booking->id,
            'paid_with' => 'digital',
            'transaction_id' => 'pay_booking_1',
            'paid_amount' => 150,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('razorpay_refunds')->insert([
            'id' => (string) Str::uuid(),
            'razorpay_payment_id' => 'pay_booking_1',
            'amount' => 40,
            'status' => RazorpayRefund::STATUS_PROCESSED,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = $this->service->paymentsForBooking($booking->fresh());

        $this->assertCount(1, $rows);
        $this->assertSame('pay_booking_1', $rows[0]['payment_id']);
        $this->assertSame(150.0, $rows[0]['amount']);
        $this->assertSame(40.0, $rows[0]['amount_refunded']);
        $this->assertSame(110.0, $rows[0]['refundable_amount']);
    }

    public function test_ignores_non_razorpay_transaction_ids(): void
    {
        $bookingId = (string) Str::uuid();
        DB::table('bookings')->insert([
            'id' => $bookingId,
            'readable_id' => 'PKTEST2',
            'booking_status' => 'canceled',
            'transaction_id' => 'LOCAL-PEND-REFUND-004',
            'is_paid' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $booking = Booking::query()->findOrFail($bookingId);
        DB::table('booking_partial_payments')->insert([
            'id' => (string) Str::uuid(),
            'booking_id' => $booking->id,
            'paid_with' => 'digital',
            'transaction_id' => 'LOCAL-PEND-REFUND-004',
            'paid_amount' => 150,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame([], $this->service->paymentsForBooking($booking->fresh()));
    }
}
