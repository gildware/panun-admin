<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_progress') || Schema::hasColumn('lead_progress', 'customer_price_note')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            $table->string('customer_price_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_progress') || ! Schema::hasColumn('lead_progress', 'customer_price_note')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            $table->dropColumn('customer_price_note');
        });
    }
};
