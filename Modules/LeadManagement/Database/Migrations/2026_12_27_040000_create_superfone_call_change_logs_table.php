<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('superfone_call_change_logs')) {
            return;
        }

        Schema::create('superfone_call_change_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('superfone_call_id');
            $table->string('action', 64);
            $table->string('summary', 500);
            $table->json('details')->nullable();
            $table->string('changed_by', 64)->nullable();
            $table->timestamps();

            $table->index(['superfone_call_id', 'created_at'], 'superfone_call_change_logs_call_created_idx');
            $table->index('action', 'superfone_call_change_logs_action_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('superfone_call_change_logs');
    }
};
