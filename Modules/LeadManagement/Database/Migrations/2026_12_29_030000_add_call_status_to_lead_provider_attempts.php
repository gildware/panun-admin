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
            if (! Schema::hasColumn('lead_provider_attempts', 'call_status')) {
                $table->string('call_status', 32)->nullable()->after('response');
            }
        });

        if (Schema::hasColumn('lead_provider_attempts', 'staff_locked')) {
            DB::table('lead_provider_attempts')
                ->where(function ($query) {
                    $query->where('staff_locked', false)->orWhereNull('staff_locked');
                })
                ->where('note', 'Logged from provider call')
                ->whereIn('response', ['called', 'busy', 'no_answer'])
                ->update(['response' => '']);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_provider_attempts') || ! Schema::hasColumn('lead_provider_attempts', 'call_status')) {
            return;
        }

        Schema::table('lead_provider_attempts', function (Blueprint $table) {
            $table->dropColumn('call_status');
        });
    }
};
