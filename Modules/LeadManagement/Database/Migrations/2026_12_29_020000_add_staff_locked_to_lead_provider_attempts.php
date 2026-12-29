<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_provider_attempts')) {
            return;
        }

        Schema::table('lead_provider_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('lead_provider_attempts', 'staff_locked')) {
                $table->boolean('staff_locked')->default(false);
            }
        });

        DB::table('lead_provider_attempts')
            ->where(function ($query) {
                $query->whereNull('note')
                    ->orWhere('note', '!=', 'Logged from provider call');
            })
            ->update(['staff_locked' => true]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_provider_attempts') || ! Schema::hasColumn('lead_provider_attempts', 'staff_locked')) {
            return;
        }

        Schema::table('lead_provider_attempts', function (Blueprint $table) {
            $table->dropColumn('staff_locked');
        });
    }
};
