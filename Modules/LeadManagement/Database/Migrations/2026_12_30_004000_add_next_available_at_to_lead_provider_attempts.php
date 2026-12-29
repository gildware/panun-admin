<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_provider_attempts')) {
            return;
        }

        Schema::table('lead_provider_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('lead_provider_attempts', 'next_available_at')) {
                $table->timestamp('next_available_at')->nullable()->after('response');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_provider_attempts') || ! Schema::hasColumn('lead_provider_attempts', 'next_available_at')) {
            return;
        }

        Schema::table('lead_provider_attempts', function (Blueprint $table) {
            $table->dropColumn('next_available_at');
        });
    }
};
