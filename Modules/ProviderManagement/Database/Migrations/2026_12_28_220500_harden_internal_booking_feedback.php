<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addSourceColumn('provider_incidents');
        $this->addSourceColumn('customer_incidents');

        $this->backfillProviderSources();
        $this->backfillCustomerSources();
        $this->dedupeStaffIncidents('provider_incidents', 'provider_id');
        $this->dedupeStaffIncidents('customer_incidents', 'customer_id');

        $this->addUniqueIndex('provider_incidents', 'provider_id', 'provider_incidents_staff_unique');
        $this->addUniqueIndex('customer_incidents', 'customer_id', 'customer_incidents_staff_unique');

        if (! Schema::hasTable('provider_incident_revisions')) {
            Schema::create('provider_incident_revisions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('provider_incident_id')->index();
                $table->string('incident_type', 32);
                $table->json('tags')->nullable();
                $table->integer('score_delta')->default(0);
                $table->text('notes')->nullable();
                $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_incident_revisions')) {
            Schema::create('customer_incident_revisions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_incident_id')->index();
                $table->string('incident_type', 32);
                $table->json('tags')->nullable();
                $table->integer('score_delta')->default(0);
                $table->text('notes')->nullable();
                $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('feedback_tag_configs')) {
            DB::table('feedback_tag_configs')
                ->where('entity_type', 'provider')
                ->where('feedback_type', 'complaint')
                ->where('tag_key', 'reopened')
                ->update(['is_system' => true]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_incident_revisions');
        Schema::dropIfExists('provider_incident_revisions');

        $this->dropUniqueIndex('provider_incidents', 'provider_incidents_staff_unique');
        $this->dropUniqueIndex('customer_incidents', 'customer_incidents_staff_unique');

        $this->dropSourceColumn('provider_incidents');
        $this->dropSourceColumn('customer_incidents');
    }

    private function addSourceColumn(string $table): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, 'source')) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->string('source', 16)->default('staff')->after('incident_type')->index();
        });
    }

    private function dropSourceColumn(string $table): void
    {
        if (Schema::hasTable($table) && Schema::hasColumn($table, 'source')) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('source');
            });
        }
    }

    private function backfillProviderSources(): void
    {
        if (! Schema::hasTable('provider_incidents') || ! Schema::hasColumn('provider_incidents', 'source')) {
            return;
        }

        DB::table('provider_incidents')
            ->where(function ($query) {
                $query->where('action_type', 'reopened')
                    ->orWhere('tags', 'like', '%"reopened"%');
            })
            ->update(['source' => 'system']);
    }

    private function backfillCustomerSources(): void
    {
        if (! Schema::hasTable('customer_incidents') || ! Schema::hasColumn('customer_incidents', 'source')) {
            return;
        }

        DB::table('customer_incidents')
            ->where(function ($query) {
                $query->where('notes', 'Auto: loss-making (scaled-to-payments) settlement.')
                    ->orWhere('tags', 'like', '%"loss_making_booking"%');
            })
            ->update(['source' => 'system']);
    }

    private function dedupeStaffIncidents(string $table, string $partyColumn): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'source')) {
            return;
        }

        $duplicates = DB::table($table)
            ->select('booking_id', $partyColumn, 'action_type', DB::raw('MAX(id) as keep_id'))
            ->where('source', 'staff')
            ->groupBy('booking_id', $partyColumn, 'action_type')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $row) {
            DB::table($table)
                ->where('booking_id', $row->booking_id)
                ->where($partyColumn, $row->{$partyColumn})
                ->where('action_type', $row->action_type)
                ->where('source', 'staff')
                ->where('id', '!=', $row->keep_id)
                ->delete();
        }
    }

    private function addUniqueIndex(string $table, string $partyColumn, string $indexName): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'source')) {
            return;
        }

        $exists = collect(DB::select('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$indexName]))->isNotEmpty();
        if ($exists) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($partyColumn, $indexName) {
            $blueprint->unique(['booking_id', $partyColumn, 'action_type', 'source'], $indexName);
        });
    }

    private function dropUniqueIndex(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $exists = collect(DB::select('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$indexName]))->isNotEmpty();
        if (! $exists) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
            $blueprint->dropUnique($indexName);
        });
    }
};
