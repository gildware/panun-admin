<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('booking_followups')) {
            return;
        }

        Schema::table('booking_followups', function (Blueprint $table) {
            if (! Schema::hasColumn('booking_followups', 'called_from_number')) {
                $table->string('called_from_number', 32)->nullable()->after('call_medium');
            }
            if (! Schema::hasColumn('booking_followups', 'call_format')) {
                $table->string('call_format', 24)->nullable()->after('call_direction');
            }
            if (! Schema::hasColumn('booking_followups', 'conference_participants')) {
                $table->json('conference_participants')->nullable()->after('called_provider_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('booking_followups')) {
            return;
        }

        Schema::table('booking_followups', function (Blueprint $table) {
            foreach (['conference_participants', 'call_format', 'called_from_number'] as $col) {
                if (Schema::hasColumn('booking_followups', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
