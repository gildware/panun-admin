<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->string('wrapup_call_status', 32)->nullable()->after('wrapup_remarks');
            $table->index('wrapup_call_status', 'superfone_calls_wrapup_call_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->dropIndex('superfone_calls_wrapup_call_status_idx');
            $table->dropColumn('wrapup_call_status');
        });
    }
};
