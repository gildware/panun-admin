<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_links', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_links', 'purpose')) {
                $table->string('purpose', 32)->default('customer')->after('payer_email')->index();
            }
            if (! Schema::hasColumn('payment_links', 'applied_booking_id')) {
                $table->uuid('applied_booking_id')->nullable()->after('context_id')->index();
            }
            if (! Schema::hasColumn('payment_links', 'booking_partial_payment_id')) {
                $table->uuid('booking_partial_payment_id')->nullable()->after('applied_booking_id');
            }
        });

        if (Schema::hasColumn('payment_links', 'context_id')) {
            Schema::table('payment_links', function (Blueprint $table) {
                $table->string('context_id', 64)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('payment_links', function (Blueprint $table) {
            foreach (['purpose', 'applied_booking_id', 'booking_partial_payment_id'] as $column) {
                if (Schema::hasColumn('payment_links', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
