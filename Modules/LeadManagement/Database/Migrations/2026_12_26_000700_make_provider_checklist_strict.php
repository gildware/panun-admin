<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('provider_checklist_items')) {
            Schema::table('provider_checklist_items', function (Blueprint $table) {
                if (! Schema::hasColumn('provider_checklist_items', 'sort_order')) {
                    $table->unsignedInteger('sort_order')->default(0)->after('is_active');
                }
                if (! Schema::hasColumn('provider_checklist_items', 'requires_provider')) {
                    $table->boolean('requires_provider')->default(false)->after('sort_order');
                }
            });

            $defaults = [
                'Brief Introduction Call Done' => ['sort_order' => 1, 'requires_provider' => false],
                'Form Sent' => ['sort_order' => 2, 'requires_provider' => false],
                'Main Call Done' => ['sort_order' => 3, 'requires_provider' => false],
                'Provider Added In Admin' => ['sort_order' => 4, 'requires_provider' => true],
            ];

            foreach ($defaults as $name => $values) {
                DB::table('provider_checklist_items')
                    ->where('name', $name)
                    ->update($values);
            }

            $unordered = DB::table('provider_checklist_items')
                ->where('sort_order', 0)
                ->orderBy('id')
                ->pluck('id');
            $next = (int) DB::table('provider_checklist_items')->max('sort_order');
            foreach ($unordered as $id) {
                $next++;
                DB::table('provider_checklist_items')->where('id', $id)->update(['sort_order' => $next]);
            }
        }

        if (Schema::hasTable('lead_provider_checklist') && ! Schema::hasColumn('lead_provider_checklist', 'provider_id')) {
            Schema::table('lead_provider_checklist', function (Blueprint $table) {
                $table->uuid('provider_id')->nullable()->after('is_done');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lead_provider_checklist') && Schema::hasColumn('lead_provider_checklist', 'provider_id')) {
            Schema::table('lead_provider_checklist', function (Blueprint $table) {
                $table->dropColumn('provider_id');
            });
        }

        if (Schema::hasTable('provider_checklist_items')) {
            Schema::table('provider_checklist_items', function (Blueprint $table) {
                foreach (['requires_provider', 'sort_order'] as $column) {
                    if (Schema::hasColumn('provider_checklist_items', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
