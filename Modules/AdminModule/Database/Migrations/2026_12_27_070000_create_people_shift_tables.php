<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('people_shift_templates')) {
            Schema::create('people_shift_templates', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name', 80);
                $table->string('start_time', 5); // HH:MM in IST
                $table->string('end_time', 5);   // HH:MM in IST
                $table->unsignedSmallInteger('grace_minutes')->default(10);
                $table->unsignedSmallInteger('max_break_minutes')->default(45);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            $now = now();
            DB::table('people_shift_templates')->insert([
                [
                    'id' => (string) Str::uuid(),
                    'name' => 'Morning Shift',
                    'start_time' => '09:00',
                    'end_time' => '18:00',
                    'grace_minutes' => 10,
                    'max_break_minutes' => 45,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'id' => (string) Str::uuid(),
                    'name' => 'Mid Shift',
                    'start_time' => '11:00',
                    'end_time' => '20:00',
                    'grace_minutes' => 10,
                    'max_break_minutes' => 45,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'id' => (string) Str::uuid(),
                    'name' => 'Evening Shift',
                    'start_time' => '12:00',
                    'end_time' => '21:00',
                    'grace_minutes' => 10,
                    'max_break_minutes' => 45,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        if (! Schema::hasTable('people_shift_overrides')) {
            Schema::create('people_shift_overrides', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('user_id')->index();
                $table->date('shift_date');
                $table->string('start_time', 5)->nullable();
                $table->string('end_time', 5)->nullable();
                $table->boolean('is_off')->default(false);
                $table->string('note', 255)->nullable();
                $table->uuid('created_by')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'shift_date']);
                $table->index(['shift_date']);
            });
        }

        if (Schema::hasTable('people_profiles')) {
            Schema::table('people_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('people_profiles', 'shift_template_id')) {
                    $table->uuid('shift_template_id')->nullable()->after('work_schedule')->index();
                }
                if (! Schema::hasColumn('people_profiles', 'shift_start_time')) {
                    $table->string('shift_start_time', 5)->nullable()->after('shift_template_id');
                }
                if (! Schema::hasColumn('people_profiles', 'shift_end_time')) {
                    $table->string('shift_end_time', 5)->nullable()->after('shift_start_time');
                }
                if (! Schema::hasColumn('people_profiles', 'shift_grace_minutes')) {
                    $table->unsignedSmallInteger('shift_grace_minutes')->nullable()->after('shift_end_time');
                }
                if (! Schema::hasColumn('people_profiles', 'require_panel_login')) {
                    $table->boolean('require_panel_login')->default(true)->after('shift_grace_minutes');
                }
            });
        }

        if (! Schema::hasTable('staff_shift_settings')) {
            Schema::create('staff_shift_settings', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedSmallInteger('idle_cutoff_minutes')->default(5);
                $table->unsignedSmallInteger('background_flag_minutes')->default(15);
                $table->unsignedSmallInteger('away_modal_min_minutes')->default(5);
                $table->boolean('away_modal_allow_snooze')->default(true);
                $table->unsignedSmallInteger('nudge_after_minutes')->default(10);
                $table->unsignedSmallInteger('escalate_after_minutes')->default(20);
                $table->unsignedSmallInteger('mid_shift_drop_minutes')->default(15);
                $table->unsignedSmallInteger('call_check_before_minutes')->default(2);
                $table->unsignedSmallInteger('call_check_after_minutes')->default(1);
                $table->unsignedSmallInteger('call_post_check_minutes')->default(15);
                $table->boolean('whatsapp_alerts_enabled')->default(false);
                $table->string('whatsapp_template_name', 120)->nullable();
                $table->string('whatsapp_template_language', 16)->default('en');
                $table->string('default_shift_start', 5)->default('09:00');
                $table->string('default_shift_end', 5)->default('18:00');
                $table->timestamps();
            });

            DB::table('staff_shift_settings')->insert([
                'id' => (string) Str::uuid(),
                'idle_cutoff_minutes' => 5,
                'background_flag_minutes' => 15,
                'away_modal_min_minutes' => 5,
                'away_modal_allow_snooze' => true,
                'nudge_after_minutes' => 10,
                'escalate_after_minutes' => 20,
                'mid_shift_drop_minutes' => 15,
                'call_check_before_minutes' => 2,
                'call_check_after_minutes' => 1,
                'call_post_check_minutes' => 15,
                'whatsapp_alerts_enabled' => false,
                'whatsapp_template_name' => null,
                'whatsapp_template_language' => 'en',
                'default_shift_start' => '09:00',
                'default_shift_end' => '18:00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('people_profiles')) {
            Schema::table('people_profiles', function (Blueprint $table) {
                $cols = array_filter([
                    'shift_template_id',
                    'shift_start_time',
                    'shift_end_time',
                    'shift_grace_minutes',
                    'require_panel_login',
                ], fn (string $col) => Schema::hasColumn('people_profiles', $col));

                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('staff_shift_settings');
        Schema::dropIfExists('people_shift_overrides');
        Schema::dropIfExists('people_shift_templates');
    }
};
