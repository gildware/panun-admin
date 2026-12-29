<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('razorpay_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('razorpay_payment_id')->index();
            $table->string('razorpay_refund_id')->nullable()->unique();
            $table->string('razorpay_order_id')->nullable()->index();
            $table->decimal('amount', 24, 2);
            $table->string('currency_code', 8)->default('INR');
            $table->string('status', 24)->default('pending')->index();
            $table->string('speed', 16)->default('normal');
            $table->text('note')->nullable();
            $table->uuid('payment_link_id')->nullable()->index();
            $table->uuid('booking_id')->nullable()->index();
            $table->uuid('ledger_transaction_id')->nullable();
            $table->uuid('created_by')->nullable()->index();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::table('payment_links', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_links', 'refunded_amount')) {
                $table->decimal('refunded_amount', 24, 2)->default(0)->after('amount');
            }
            if (! Schema::hasColumn('payment_links', 'razorpay_refund_id')) {
                $table->string('razorpay_refund_id')->nullable()->after('razorpay_payment_id');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('razorpay_refunds');

        Schema::table('payment_links', function (Blueprint $table) {
            foreach (['refunded_amount', 'razorpay_refund_id'] as $column) {
                if (Schema::hasColumn('payment_links', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
