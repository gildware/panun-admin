<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Services\SuperfoneCallService;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('superfone_calls') || ! Schema::hasTable('leads')) {
            return;
        }

        app(SuperfoneCallService::class)->releaseCallsWithMissingLeads();
    }

    public function down(): void
    {
        // Call links cleared after a deleted lead are not restored.
    }
};
