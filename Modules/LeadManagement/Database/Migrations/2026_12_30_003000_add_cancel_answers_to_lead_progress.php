<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_progress')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            if (! Schema::hasColumn('lead_progress', 'cancel_answers')) {
                $table->json('cancel_answers')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_progress') || ! Schema::hasColumn('lead_progress', 'cancel_answers')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            $table->dropColumn('cancel_answers');
        });
    }
};
