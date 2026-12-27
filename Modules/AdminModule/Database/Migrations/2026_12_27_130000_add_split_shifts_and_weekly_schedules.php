<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('people_shift_templates') && ! Schema::hasColumn('people_shift_templates', 'shift_slots')) {
            Schema::table('people_shift_templates', function (Blueprint $table) {
                $table->json('shift_slots')->nullable()->after('end_time');
            });
        }

        if (Schema::hasTable('people_shift_overrides') && ! Schema::hasColumn('people_shift_overrides', 'shift_slots')) {
            Schema::table('people_shift_overrides', function (Blueprint $table) {
                $table->json('shift_slots')->nullable()->after('end_time');
            });
        }

        if (Schema::hasTable('people_profiles') && ! Schema::hasColumn('people_profiles', 'shift_slots')) {
            Schema::table('people_profiles', function (Blueprint $table) {
                $table->json('shift_slots')->nullable()->after('shift_end_time');
            });
        }

        if (! Schema::hasTable('people_shift_weekly_schedules')) {
            Schema::create('people_shift_weekly_schedules', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('user_id')->index();
                $table->string('day_of_week', 3); // mon, tue, wed, thu, fri, sat, sun
                $table->boolean('is_off')->default(false);
                $table->json('shift_slots')->nullable();
                $table->string('note', 120)->nullable();
                $table->uuid('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'day_of_week'], 'psws_user_day_unique');
                $table->index(['day_of_week']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('people_shift_weekly_schedules');

        if (Schema::hasTable('people_profiles') && Schema::hasColumn('people_profiles', 'shift_slots')) {
            Schema::table('people_profiles', function (Blueprint $table) {
                $table->dropColumn('shift_slots');
            });
        }

        if (Schema::hasTable('people_shift_overrides') && Schema::hasColumn('people_shift_overrides', 'shift_slots')) {
            Schema::table('people_shift_overrides', function (Blueprint $table) {
                $table->dropColumn('shift_slots');
            });
        }

        if (Schema::hasTable('people_shift_templates') && Schema::hasColumn('people_shift_templates', 'shift_slots')) {
            Schema::table('people_shift_templates', function (Blueprint $table) {
                $table->dropColumn('shift_slots');
            });
        }
    }
};
