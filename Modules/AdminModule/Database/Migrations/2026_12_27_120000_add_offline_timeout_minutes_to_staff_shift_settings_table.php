<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_shift_settings')) {
            Schema::table('staff_shift_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_shift_settings', 'offline_timeout_minutes')) {
                    $table->unsignedSmallInteger('offline_timeout_minutes')->default(5)->after('idle_cutoff_minutes');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('staff_shift_settings') && Schema::hasColumn('staff_shift_settings', 'offline_timeout_minutes')) {
            Schema::table('staff_shift_settings', function (Blueprint $table) {
                $table->dropColumn('offline_timeout_minutes');
            });
        }
    }
};
