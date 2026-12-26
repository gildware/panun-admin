<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_manager_findings', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_manager_findings', 'team_lead_user_id')) {
                $table->uuid('team_lead_user_id')->nullable()->after('owner_user_id');
            }
            if (! Schema::hasColumn('ai_manager_findings', 'notified_severity')) {
                $table->string('notified_severity', 16)->nullable()->after('notified_at');
            }
            if (! Schema::hasColumn('ai_manager_findings', 'notify_deferred_at')) {
                $table->timestamp('notify_deferred_at')->nullable()->after('notified_severity');
            }
            if (! Schema::hasColumn('ai_manager_findings', 'escalated_at')) {
                $table->timestamp('escalated_at')->nullable()->after('notify_deferred_at');
            }
            if (! Schema::hasColumn('ai_manager_findings', 'escalation_level')) {
                $table->unsignedTinyInteger('escalation_level')->default(0)->after('escalated_at');
            }
        });

        if (! Schema::hasTable('ai_manager_digests')) {
            Schema::create('ai_manager_digests', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('user_id')->index();
                $table->string('kind', 20);
                $table->date('digest_date');
                $table->string('title');
                $table->text('summary');
                $table->json('payload');
                $table->boolean('used_ai')->default(false);
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'kind', 'digest_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_manager_digests');

        Schema::table('ai_manager_findings', function (Blueprint $table) {
            foreach (['team_lead_user_id', 'notified_severity', 'notify_deferred_at', 'escalated_at', 'escalation_level'] as $column) {
                if (Schema::hasColumn('ai_manager_findings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
