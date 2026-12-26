<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->dateTime('wrapup_reverted_at')->nullable()->after('wrapup_skip_reason');
            $table->string('wrapup_reverted_by', 64)->nullable()->after('wrapup_reverted_at');
            $table->string('wrapup_revert_reason', 500)->nullable()->after('wrapup_reverted_by');
            $table->string('wrapup_reverted_skip_reason', 500)->nullable()->after('wrapup_revert_reason');
        });
    }

    public function down(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->dropColumn([
                'wrapup_reverted_at',
                'wrapup_reverted_by',
                'wrapup_revert_reason',
                'wrapup_reverted_skip_reason',
            ]);
        });
    }
};
