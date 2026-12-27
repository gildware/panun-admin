<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_active_devices')) {
            return;
        }

        Schema::create('staff_active_devices', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('user_id');
            $table->string('device_key', 64);
            $table->string('session_id', 120)->nullable();
            $table->string('device_type', 16)->default('desktop');
            $table->boolean('is_desktop_mode_spoof')->default(false);
            $table->string('device_label', 120)->nullable();
            $table->string('platform', 40)->nullable();
            $table->string('browser', 40)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('presence_status', 20)->default('online');
            $table->string('last_url_path', 255)->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('logged_out_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_key'], 'sad_user_device_key_unique');
            $table->index(['user_id', 'last_seen_at'], 'sad_user_last_seen_idx');
            $table->index(['user_id', 'session_id'], 'sad_user_session_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_active_devices');
    }
};
