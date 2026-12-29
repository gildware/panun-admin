<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_progress') || Schema::hasColumn('lead_progress', 'no_quote')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            $table->boolean('no_quote')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_progress') || ! Schema::hasColumn('lead_progress', 'no_quote')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            $table->dropColumn('no_quote');
        });
    }
};
