<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Support\LeadProgressCatalog;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lead_progress')) {
            Schema::table('lead_progress', function (Blueprint $table) {
                if (! Schema::hasColumn('lead_progress', 'customer_needed_at')) {
                    $table->timestamp('customer_needed_at')->nullable();
                }
                if (! Schema::hasColumn('lead_progress', 'slot_offered_at')) {
                    $table->timestamp('slot_offered_at')->nullable();
                }
                if (! Schema::hasColumn('lead_progress', 'cancel_detail')) {
                    $table->string('cancel_detail', 255)->nullable();
                }
            });
        }

        if (! Schema::hasTable('lead_cancellation_reasons') || ! Schema::hasColumn('lead_cancellation_reasons', 'code')) {
            return;
        }

        $now = now();

        foreach (LeadProgressCatalog::REASONS as $code => $reason) {
            $id = DB::table('lead_cancellation_reasons')->where('code', $code)->value('id');
            $payload = [
                'name' => $reason['name'],
                'description' => $reason['description'],
                'followup_label' => LeadProgressCatalog::FOLLOWUP_LABEL,
                'is_active' => true,
                'updated_at' => $now,
            ];
            if ($id) {
                DB::table('lead_cancellation_reasons')->where('id', $id)->update($payload);
            } else {
                $id = DB::table('lead_cancellation_reasons')->insertGetId($payload + [
                    'code' => $code,
                    'created_at' => $now,
                ]);
            }

            $keep = [];
            foreach ($reason['options'] as $option) {
                $names = array_values(array_unique(array_merge([$option], $reason['aliases'][$option] ?? [])));
                $existing = DB::table('lead_reason_followup_options')
                    ->where('reason_type', 'cancellation_reason')
                    ->where('reason_id', $id)
                    ->whereIn('name', $names)
                    ->orderBy('id')
                    ->first();
                if ($existing) {
                    DB::table('lead_reason_followup_options')->where('id', $existing->id)->update([
                        'name' => $option,
                        'is_active' => true,
                        'updated_at' => $now,
                    ]);
                    $keep[] = $existing->id;
                    continue;
                }
                $keep[] = DB::table('lead_reason_followup_options')->insertGetId([
                    'reason_type' => 'cancellation_reason',
                    'reason_id' => $id,
                    'name' => $option,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('lead_reason_followup_options')
                ->where('reason_type', 'cancellation_reason')
                ->where('reason_id', $id)
                ->whereNotIn('id', $keep ?: [0])
                ->update(['is_active' => false, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_progress')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            foreach (['customer_needed_at', 'slot_offered_at', 'cancel_detail'] as $column) {
                if (Schema::hasColumn('lead_progress', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
