<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('superfone_calls') || Schema::hasColumn('superfone_calls', 'wrapup_followup_snapshot')) {
            return;
        }

        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->json('wrapup_followup_snapshot')->nullable()->after('wrapup_call_status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('superfone_calls') || ! Schema::hasColumn('superfone_calls', 'wrapup_followup_snapshot')) {
            return;
        }

        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->dropColumn('wrapup_followup_snapshot');
        });
    }
};
