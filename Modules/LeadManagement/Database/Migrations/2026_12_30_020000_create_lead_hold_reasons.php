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
        $this->createReasonTable('lead_hold_reasons');
        $this->createReasonTable('provider_hold_reasons');
        $this->seedReasons('lead_hold_reasons', 'hold_reason', LeadProgressCatalog::HOLD_REASONS);
        $this->seedReasons('provider_hold_reasons', 'provider_hold_reason', LeadProgressCatalog::PROVIDER_HOLD_REASONS);
    }

    public function down(): void
    {
        if (Schema::hasTable('lead_reason_followup_options')) {
            DB::table('lead_reason_followup_options')->whereIn('reason_type', ['hold_reason', 'provider_hold_reason'])->delete();
        }
        Schema::dropIfExists('lead_hold_reasons');
        Schema::dropIfExists('provider_hold_reasons');
    }

    private function createReasonTable(string $table): void
    {
        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint) {
            $blueprint->id();
            $blueprint->string('name');
            $blueprint->text('description')->nullable();
            $blueprint->string('followup_label')->nullable();
            $blueprint->string('code', 32)->nullable()->index();
            $blueprint->boolean('is_active')->default(true);
            $blueprint->timestamps();
        });
    }

    /**
     * @param  array<string, array{name: string, description: string, options: list<string>}>  $reasons
     */
    private function seedReasons(string $table, string $reasonType, array $reasons): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasTable('lead_reason_followup_options')) {
            return;
        }

        $now = now();
        foreach ($reasons as $code => $reason) {
            $id = DB::table($table)->where('code', $code)->value('id');
            $payload = [
                'name' => $reason['name'],
                'description' => $reason['description'],
                'followup_label' => LeadProgressCatalog::HOLD_FOLLOWUP_LABEL,
                'is_active' => true,
                'updated_at' => $now,
            ];
            if ($id) {
                DB::table($table)->where('id', $id)->update($payload);
            } else {
                $id = DB::table($table)->insertGetId($payload + [
                    'code' => $code,
                    'created_at' => $now,
                ]);
            }

            foreach ($reason['options'] as $option) {
                $existing = DB::table('lead_reason_followup_options')
                    ->where('reason_type', $reasonType)
                    ->where('reason_id', $id)
                    ->where('name', $option)
                    ->value('id');
                if ($existing) {
                    DB::table('lead_reason_followup_options')->where('id', $existing)->update([
                        'is_active' => true,
                        'updated_at' => $now,
                    ]);
                    continue;
                }
                DB::table('lead_reason_followup_options')->insert([
                    'reason_type' => $reasonType,
                    'reason_id' => $id,
                    'name' => $option,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
