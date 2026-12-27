<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_followups', function (Blueprint $table) {
            if (! Schema::hasColumn('booking_followups', 'call_medium')) {
                $table->string('call_medium', 32)->nullable()->after('contact_channel');
            }
            if (! Schema::hasColumn('booking_followups', 'call_direction')) {
                $table->string('call_direction', 16)->nullable()->after('call_medium');
            }
            if (! Schema::hasColumn('booking_followups', 'call_duration_seconds')) {
                $table->unsignedInteger('call_duration_seconds')->nullable()->after('call_direction');
            }
            if (! Schema::hasColumn('booking_followups', 'call_status')) {
                $table->string('call_status', 32)->nullable()->after('call_duration_seconds');
            }
            if (! Schema::hasColumn('booking_followups', 'whatsapp_status')) {
                $table->string('whatsapp_status', 24)->nullable()->after('call_status');
            }
            if (! Schema::hasColumn('booking_followups', 'whatsapp_sent_at')) {
                $table->dateTime('whatsapp_sent_at')->nullable()->after('whatsapp_status');
            }
            if (! Schema::hasColumn('booking_followups', 'whatsapp_message_id')) {
                $table->string('whatsapp_message_id', 191)->nullable()->after('whatsapp_sent_at');
            }
            if (! Schema::hasColumn('booking_followups', 'whatsapp_body')) {
                $table->text('whatsapp_body')->nullable()->after('whatsapp_message_id');
            }
            if (! Schema::hasColumn('booking_followups', 'whatsapp_skip_reason')) {
                $table->string('whatsapp_skip_reason', 500)->nullable()->after('whatsapp_body');
            }
            if (! Schema::hasColumn('booking_followups', 'whatsapp_error')) {
                $table->string('whatsapp_error', 500)->nullable()->after('whatsapp_skip_reason');
            }

            $table->index(['whatsapp_status', 'created_at'], 'booking_followups_wa_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('booking_followups', function (Blueprint $table) {
            $table->dropIndex('booking_followups_wa_status_created_idx');
            $table->dropColumn([
                'call_medium',
                'call_direction',
                'call_duration_seconds',
                'call_status',
                'whatsapp_status',
                'whatsapp_sent_at',
                'whatsapp_message_id',
                'whatsapp_body',
                'whatsapp_skip_reason',
                'whatsapp_error',
            ]);
        });
    }
};
