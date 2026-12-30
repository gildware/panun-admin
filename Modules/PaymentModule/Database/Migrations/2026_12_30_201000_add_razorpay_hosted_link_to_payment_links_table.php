<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_links', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_links', 'razorpay_payment_link_id')) {
                $table->string('razorpay_payment_link_id', 64)->nullable()->after('razorpay_order_id')->index();
            }
            if (! Schema::hasColumn('payment_links', 'razorpay_short_url')) {
                $table->string('razorpay_short_url', 255)->nullable()->after('razorpay_payment_link_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payment_links', function (Blueprint $table) {
            foreach (['razorpay_short_url', 'razorpay_payment_link_id'] as $column) {
                if (Schema::hasColumn('payment_links', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
