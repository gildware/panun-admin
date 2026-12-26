<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_manager_findings', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_manager_findings', 'focus_key')) {
                $table->string('focus_key', 80)->nullable()->after('visit_label');
            }
            if (! Schema::hasColumn('ai_manager_findings', 'snoozed_until')) {
                $table->timestamp('snoozed_until')->nullable()->after('notified_at');
            }
            if (! Schema::hasColumn('ai_manager_findings', 'dismiss_reason')) {
                $table->string('dismiss_reason', 500)->nullable()->after('snoozed_until');
            }
            if (! Schema::hasColumn('ai_manager_findings', 'resolved_by')) {
                $table->uuid('resolved_by')->nullable()->after('resolved_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_manager_findings', function (Blueprint $table) {
            foreach (['focus_key', 'snoozed_until', 'dismiss_reason', 'resolved_by'] as $column) {
                if (Schema::hasColumn('ai_manager_findings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
