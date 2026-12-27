<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_shift_alerts')) {
            return;
        }

        Schema::create('staff_shift_alerts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('user_id');
            $table->date('shift_date');
            $table->string('alert_type', 40);
            $table->string('reference_key', 80);
            $table->json('sent_channels')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['user_id', 'alert_type', 'reference_key'], 'ssa_unique_alert');
            $table->index(['shift_date', 'user_id'], 'ssa_date_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_shift_alerts');
    }
};
