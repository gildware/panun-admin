<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('share_token', 64)->unique();
            $table->uuid('payment_request_id')->unique();
            $table->string('payer_type', 16)->index();
            $table->uuid('payer_id')->index();
            $table->string('payer_name')->nullable();
            $table->string('payer_phone', 32)->nullable();
            $table->string('payer_email')->nullable();
            $table->decimal('amount', 24, 2);
            $table->string('currency_code', 8)->default('INR');
            $table->text('note')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->uuid('created_by')->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->uuid('cancelled_by')->nullable();
            $table->string('razorpay_order_id')->nullable()->index();
            $table->string('razorpay_payment_id')->nullable()->index();
            $table->uuid('ledger_transaction_id')->nullable();
            $table->string('context_type', 32)->nullable()->index();
            $table->uuid('context_id')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_links');
    }
};
