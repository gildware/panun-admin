<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_manager_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('rule_key', 80);
            $table->string('severity', 16);
            $table->string('entity_type', 40);
            $table->string('entity_id', 64);
            $table->string('fingerprint', 191)->unique();
            $table->uuid('owner_user_id')->nullable()->index();
            $table->string('title');
            $table->text('problem');
            $table->json('fix_steps');
            $table->string('visit_url', 500);
            $table->string('visit_label', 80)->default('Visit page');
            $table->string('status', 20)->default('open')->index();
            $table->timestamp('first_detected_at')->nullable();
            $table->timestamp('last_detected_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'owner_user_id']);
            $table->index(['rule_key', 'status']);
        });

        Schema::create('ai_manager_runs', function (Blueprint $table) {
            $table->id();
            $table->string('rule_key', 80)->nullable();
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('resolved')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_manager_runs');
        Schema::dropIfExists('ai_manager_findings');
    }
};
