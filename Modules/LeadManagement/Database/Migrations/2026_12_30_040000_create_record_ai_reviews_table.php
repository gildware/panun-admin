<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('record_ai_reviews')) {
            return;
        }

        Schema::create('record_ai_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 16);
            $table->string('entity_id', 64);
            $table->text('summary')->nullable();
            $table->json('details')->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_ai_reviews');
    }
};
