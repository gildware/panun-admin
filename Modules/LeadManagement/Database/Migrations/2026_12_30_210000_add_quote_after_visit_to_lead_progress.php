<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_progress') || Schema::hasColumn('lead_progress', 'quote_after_visit')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            $table->boolean('quote_after_visit')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_progress') || ! Schema::hasColumn('lead_progress', 'quote_after_visit')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            $table->dropColumn('quote_after_visit');
        });
    }
};
