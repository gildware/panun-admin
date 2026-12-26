<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->string('wrapup_whatsapp_status', 24)->nullable()->after('wrapup_skip_reason');
            $table->dateTime('wrapup_whatsapp_sent_at')->nullable()->after('wrapup_whatsapp_status');
            $table->string('wrapup_whatsapp_message_id', 191)->nullable()->after('wrapup_whatsapp_sent_at');
            $table->text('wrapup_whatsapp_body')->nullable()->after('wrapup_whatsapp_message_id');
            $table->string('wrapup_whatsapp_skip_reason', 500)->nullable()->after('wrapup_whatsapp_body');
            $table->string('wrapup_whatsapp_error', 500)->nullable()->after('wrapup_whatsapp_skip_reason');

            $table->index(['wrapup_whatsapp_status', 'wrapup_completed_at'], 'superfone_calls_wrapup_wa_idx');
        });
    }

    public function down(): void
    {
        Schema::table('superfone_calls', function (Blueprint $table) {
            $table->dropIndex('superfone_calls_wrapup_wa_idx');
            $table->dropColumn([
                'wrapup_whatsapp_status',
                'wrapup_whatsapp_sent_at',
                'wrapup_whatsapp_message_id',
                'wrapup_whatsapp_body',
                'wrapup_whatsapp_skip_reason',
                'wrapup_whatsapp_error',
            ]);
        });
    }
};
