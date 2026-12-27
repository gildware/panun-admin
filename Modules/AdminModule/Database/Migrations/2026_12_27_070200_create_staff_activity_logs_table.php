<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_activity_logs')) {
            return;
        }

        Schema::create('staff_activity_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('user_id');
            $table->timestamp('occurred_at');
            $table->string('shift_context', 20)->default('on_shift');
            $table->string('category', 20); // auth, view, lookup, action, call, presence
            $table->string('event_type', 64);
            $table->string('subject_type', 32)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('phone_digits', 16)->nullable();
            $table->string('url_path', 255)->nullable();
            $table->unsignedInteger('dwell_seconds')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'occurred_at'], 'sal_user_occurred_idx');
            $table->index(['user_id', 'subject_type', 'subject_id', 'occurred_at'], 'sal_user_subject_idx');
            $table->index(['user_id', 'phone_digits', 'occurred_at'], 'sal_user_phone_idx');
            $table->index(['occurred_at'], 'sal_occurred_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_activity_logs');
    }
};
