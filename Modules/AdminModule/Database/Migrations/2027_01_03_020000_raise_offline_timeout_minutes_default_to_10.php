<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_shift_settings') || ! Schema::hasColumn('staff_shift_settings', 'offline_timeout_minutes')) {
            return;
        }

        Schema::table('staff_shift_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('offline_timeout_minutes')->default(10)->change();
        });

        DB::table('staff_shift_settings')
            ->where('offline_timeout_minutes', 5)
            ->update(['offline_timeout_minutes' => 10]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('staff_shift_settings') || ! Schema::hasColumn('staff_shift_settings', 'offline_timeout_minutes')) {
            return;
        }

        Schema::table('staff_shift_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('offline_timeout_minutes')->default(5)->change();
        });

        DB::table('staff_shift_settings')
            ->where('offline_timeout_minutes', 10)
            ->update(['offline_timeout_minutes' => 5]);
    }
};
