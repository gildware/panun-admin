<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AiManager\AiManagerSettings;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_manager_findings')) {
            DB::table('ai_manager_findings')
                ->whereIn('rule_key', AiManagerFinding::RETIRED_RULE_KEYS)
                ->orWhereIn('entity_type', AiManagerFinding::RETIRED_ENTITY_TYPES)
                ->delete();
        }

        if (Schema::hasTable('ai_manager_rule_settings')) {
            DB::table('ai_manager_rule_settings')
                ->whereIn('rule_key', AiManagerFinding::RETIRED_RULE_KEYS)
                ->delete();
        }

        AiManagerSettings::forget();
    }

    public function down(): void
    {
        // Retired WhatsApp booking draft findings are intentionally not restored.
    }
};
