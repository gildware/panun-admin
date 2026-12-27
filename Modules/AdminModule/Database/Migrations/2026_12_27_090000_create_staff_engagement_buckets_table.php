<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_engagement_buckets')) {
            return;
        }

        Schema::create('staff_engagement_buckets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('user_id');
            $table->timestamp('bucket_start');
            $table->string('shift_context', 20)->default('on_shift');
            $table->unsignedSmallInteger('online_seconds')->default(0);
            $table->unsignedSmallInteger('background_seconds')->default(0);
            $table->unsignedSmallInteger('idle_seconds')->default(0);
            $table->unsignedInteger('mouse_moves')->default(0);
            $table->unsignedInteger('mouse_distance_px')->default(0);
            $table->unsignedInteger('meaningful_clicks')->default(0);
            $table->unsignedInteger('dead_clicks')->default(0);
            $table->unsignedInteger('keystrokes')->default(0);
            $table->unsignedInteger('scrolls')->default(0);
            $table->unsignedSmallInteger('tab_switches')->default(0);
            $table->unsignedSmallInteger('route_changes')->default(0);
            $table->unsignedSmallInteger('max_same_url_seconds')->default(0);
            $table->unsignedSmallInteger('near_cutoff_resets')->default(0);
            $table->json('urls_seen')->nullable();
            $table->string('last_url_path', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'bucket_start'], 'seb_user_bucket_unique');
            $table->index(['bucket_start', 'user_id'], 'seb_bucket_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_engagement_buckets');
    }
};
