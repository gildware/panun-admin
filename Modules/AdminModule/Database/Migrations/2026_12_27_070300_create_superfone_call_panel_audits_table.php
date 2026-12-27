<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('superfone_call_panel_audits')) {
            return;
        }

        Schema::create('superfone_call_panel_audits', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('superfone_call_id')->unique();
            $table->uuid('employee_user_id')->nullable()->index();
            $table->timestamp('call_started_at')->nullable()->index();
            $table->timestamp('call_ended_at')->nullable();
            $table->string('presence_during_call', 24)->default('unknown');
            $table->string('audit_status', 32)->index();
            $table->string('matched_surface', 40)->nullable();
            $table->string('matched_subject_type', 32)->nullable();
            $table->string('matched_subject_id', 64)->nullable();
            $table->timestamp('first_viewed_at')->nullable();
            $table->unsignedInteger('dwell_seconds')->default(0);
            $table->boolean('post_call_action_taken')->default(false);
            $table->json('details')->nullable();
            $table->timestamp('audited_at');
            $table->timestamps();

            $table->index(['employee_user_id', 'call_started_at'], 'scpa_emp_started_idx');
            $table->index(['employee_user_id', 'audit_status'], 'scpa_emp_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('superfone_call_panel_audits');
    }
};
