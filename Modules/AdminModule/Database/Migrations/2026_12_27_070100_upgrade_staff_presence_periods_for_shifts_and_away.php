<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_presence_periods')) {
            return;
        }

        Schema::table('staff_presence_periods', function (Blueprint $table) {
            if (! Schema::hasColumn('staff_presence_periods', 'shift_context')) {
                $table->string('shift_context', 20)->default('on_shift')->after('ended_at');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'trigger_source')) {
                $table->string('trigger_source', 32)->nullable()->after('shift_context');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'ip_address')) {
                $table->string('ip_address', 45)->nullable()->after('trigger_source');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'device_type')) {
                $table->string('device_type', 16)->nullable()->after('ip_address');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'expected_minutes')) {
                $table->unsignedSmallInteger('expected_minutes')->nullable()->after('device_type');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'reason_category')) {
                $table->string('reason_category', 64)->nullable()->after('expected_minutes');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'reason_note')) {
                $table->text('reason_note')->nullable()->after('reason_category');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'explained_at')) {
                $table->timestamp('explained_at')->nullable()->after('reason_note');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'review_status')) {
                $table->string('review_status', 20)->nullable()->after('explained_at');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'reviewed_by')) {
                $table->uuid('reviewed_by')->nullable()->after('review_status');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'review_note')) {
                $table->string('review_note', 255)->nullable()->after('reviewed_at');
            }

            $table->index(['user_id', 'shift_context', 'started_at'], 'spp_user_shift_started_idx');
            $table->index(['review_status', 'started_at'], 'spp_review_started_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('staff_presence_periods')) {
            return;
        }

        Schema::table('staff_presence_periods', function (Blueprint $table) {
            $table->dropIndex('spp_user_shift_started_idx');
            $table->dropIndex('spp_review_started_idx');

            $cols = array_filter([
                'shift_context',
                'trigger_source',
                'ip_address',
                'device_type',
                'expected_minutes',
                'reason_category',
                'reason_note',
                'explained_at',
                'review_status',
                'reviewed_by',
                'reviewed_at',
                'review_note',
            ], fn (string $col) => Schema::hasColumn('staff_presence_periods', $col));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
