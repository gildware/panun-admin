<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('razorpay_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 24)->index();
            $table->string('razorpay_payout_id')->nullable()->unique();
            $table->string('razorpay_payout_link_id')->nullable()->unique();
            $table->string('razorpay_contact_id')->nullable()->index();
            $table->string('razorpay_fund_account_id')->nullable();
            $table->uuid('customer_id')->nullable()->index();
            $table->uuid('booking_id')->nullable()->index();
            $table->string('recipient_name');
            $table->string('recipient_phone', 32)->nullable();
            $table->string('recipient_email')->nullable();
            $table->decimal('amount', 24, 2);
            $table->string('currency_code', 8)->default('INR');
            $table->string('purpose', 32)->default('refund');
            $table->string('mode', 16)->nullable();
            $table->string('destination_label')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->string('short_url')->nullable();
            $table->string('utr')->nullable();
            $table->text('note')->nullable();
            $table->text('failure_reason')->nullable();
            $table->uuid('created_by')->nullable()->index();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('razorpay_payouts');
    }
};
