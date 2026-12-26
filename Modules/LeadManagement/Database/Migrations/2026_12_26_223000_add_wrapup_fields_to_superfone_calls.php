<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->dateTime('wrapup_required_at')->nullable()->after('manual_unmatched');
            $table->dateTime('wrapup_completed_at')->nullable()->after('wrapup_required_at');
            $table->string('wrapup_completed_by', 64)->nullable()->after('wrapup_completed_at');
            $table->text('wrapup_remarks')->nullable()->after('wrapup_completed_by');
            $table->string('wrapup_skip_reason', 500)->nullable()->after('wrapup_remarks');

            $table->index(['employee_user_id', 'wrapup_required_at', 'wrapup_completed_at'], 'superfone_calls_wrapup_lock_idx');
        });
    }

    public function down(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->dropIndex('superfone_calls_wrapup_lock_idx');
            $table->dropColumn([
                'wrapup_required_at',
                'wrapup_completed_at',
                'wrapup_completed_by',
                'wrapup_remarks',
                'wrapup_skip_reason',
            ]);
        });
    }
};
