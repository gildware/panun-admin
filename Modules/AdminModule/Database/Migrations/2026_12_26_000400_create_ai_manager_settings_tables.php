<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_manager_settings')) {
            Schema::create('ai_manager_settings', function (Blueprint $table) {
                $table->string('key', 120)->primary();
                $table->json('value')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_manager_rule_settings')) {
            Schema::create('ai_manager_rule_settings', function (Blueprint $table) {
                $table->string('rule_key', 80)->primary();
                $table->boolean('enabled')->nullable();
                $table->string('severity_override', 16)->nullable();
                $table->json('threshold_json')->nullable();
                $table->boolean('notify_owner')->default(true);
                $table->boolean('notify_team_lead')->default(false);
                $table->unsignedInteger('escalate_after_minutes')->nullable();
                $table->uuid('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_manager_settings_audit')) {
            Schema::create('ai_manager_settings_audit', function (Blueprint $table) {
                $table->id();
                $table->uuid('user_id')->nullable()->index();
                $table->string('scope', 40);
                $table->string('item_key', 120);
                $table->json('old_value')->nullable();
                $table->json('new_value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_assistant_kb_articles')) {
            Schema::create('ai_assistant_kb_articles', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('slug', 120)->unique();
                $table->string('title');
                $table->string('keywords', 500)->default('');
                $table->text('body');
                $table->string('related_routes', 500)->default('');
                $table->boolean('enabled')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_manager_llm_usage')) {
            Schema::create('ai_manager_llm_usage', function (Blueprint $table) {
                $table->id();
                $table->date('usage_date')->index();
                $table->string('source', 40);
                $table->unsignedInteger('tokens')->default(0);
                $table->uuid('user_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_manager_llm_usage');
        Schema::dropIfExists('ai_assistant_kb_articles');
        Schema::dropIfExists('ai_manager_settings_audit');
        Schema::dropIfExists('ai_manager_rule_settings');
        Schema::dropIfExists('ai_manager_settings');
    }
};
