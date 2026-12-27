<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_engagement_buckets')) {
            Schema::table('staff_engagement_buckets', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_engagement_buckets', 'desktop_seconds')) {
                    $table->unsignedSmallInteger('desktop_seconds')->default(0)->after('idle_seconds');
                }
                if (! Schema::hasColumn('staff_engagement_buckets', 'mobile_seconds')) {
                    $table->unsignedSmallInteger('mobile_seconds')->default(0)->after('desktop_seconds');
                }
                if (! Schema::hasColumn('staff_engagement_buckets', 'touch_events')) {
                    $table->unsignedInteger('touch_events')->default(0)->after('scrolls');
                }
                if (! Schema::hasColumn('staff_engagement_buckets', 'desktop_mode_spoof_hits')) {
                    $table->unsignedSmallInteger('desktop_mode_spoof_hits')->default(0)->after('near_cutoff_resets');
                }
            });
        }

        if (Schema::hasTable('staff_shift_settings')) {
            Schema::table('staff_shift_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_shift_settings', 'mobile_shift_alert_minutes')) {
                    $table->unsignedSmallInteger('mobile_shift_alert_minutes')->default(15)->after('mid_shift_drop_minutes');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('staff_engagement_buckets')) {
            Schema::table('staff_engagement_buckets', function (Blueprint $table) {
                $cols = array_filter([
                    'desktop_seconds',
                    'mobile_seconds',
                    'touch_events',
                    'desktop_mode_spoof_hits',
                ], fn (string $c) => Schema::hasColumn('staff_engagement_buckets', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('staff_shift_settings') && Schema::hasColumn('staff_shift_settings', 'mobile_shift_alert_minutes')) {
            Schema::table('staff_shift_settings', function (Blueprint $table) {
                $table->dropColumn('mobile_shift_alert_minutes');
            });
        }
    }
};
