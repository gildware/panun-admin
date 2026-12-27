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
            if (! Schema::hasColumn('staff_presence_periods', 'call_proof_path')) {
                $table->string('call_proof_path', 255)->nullable()->after('reason_note');
            }
            if (! Schema::hasColumn('staff_presence_periods', 'call_proof_original_name')) {
                $table->string('call_proof_original_name', 255)->nullable()->after('call_proof_path');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('staff_presence_periods')) {
            return;
        }

        Schema::table('staff_presence_periods', function (Blueprint $table) {
            $cols = array_filter(
                ['call_proof_path', 'call_proof_original_name'],
                fn (string $col) => Schema::hasColumn('staff_presence_periods', $col)
            );

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
