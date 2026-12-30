<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_invalid_reasons')) {
            return;
        }

        $now = now();
        $existing = DB::table('lead_invalid_reasons')
            ->whereRaw('LOWER(name) = ?', ['invalid number'])
            ->orderBy('id')
            ->first();

        $payload = [
            'name' => 'Invalid Number',
            'is_active' => true,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('lead_invalid_reasons', 'description')) {
            $payload['description'] = 'The phone number is invalid, incomplete, or cannot be reached.';
        }

        if ($existing) {
            DB::table('lead_invalid_reasons')->where('id', $existing->id)->update($payload);

            return;
        }

        DB::table('lead_invalid_reasons')->insert($payload + [
            'created_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_invalid_reasons')) {
            return;
        }

        DB::table('lead_invalid_reasons')
            ->whereRaw('LOWER(name) = ?', ['invalid number'])
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);
    }
};
