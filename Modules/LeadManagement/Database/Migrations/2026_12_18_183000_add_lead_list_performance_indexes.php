<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Speeds up /admin/lead list: ORDER BY received-at, GROUP BY lead_type,
 * unassigned handled_by filters, and open-status history lookups.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leads')) {
            Schema::table('leads', function (Blueprint $table) {
                if (! $this->indexExists('leads', 'leads_date_time_of_lead_received_index')) {
                    $table->index('date_time_of_lead_received', 'leads_date_time_of_lead_received_index');
                }
                if (! $this->indexExists('leads', 'leads_lead_type_index')) {
                    $table->index('lead_type', 'leads_lead_type_index');
                }
                if (! $this->indexExists('leads', 'leads_handled_by_index')) {
                    $table->index('handled_by', 'leads_handled_by_index');
                }
                if (
                    Schema::hasColumn('leads', 'deleted_at')
                    && ! $this->indexExists('leads', 'leads_deleted_at_received_index')
                ) {
                    $table->index(
                        ['deleted_at', 'date_time_of_lead_received'],
                        'leads_deleted_at_received_index'
                    );
                }
            });
        }

        if (Schema::hasTable('lead_type_histories')) {
            Schema::table('lead_type_histories', function (Blueprint $table) {
                if (! $this->indexExists('lead_type_histories', 'lead_type_histories_lead_type_created_index')) {
                    $table->index(
                        ['lead_id', 'type', 'created_at'],
                        'lead_type_histories_lead_type_created_index'
                    );
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leads')) {
            Schema::table('leads', function (Blueprint $table) {
                foreach ([
                    'leads_date_time_of_lead_received_index',
                    'leads_lead_type_index',
                    'leads_handled_by_index',
                    'leads_deleted_at_received_index',
                ] as $index) {
                    if ($this->indexExists('leads', $index)) {
                        $table->dropIndex($index);
                    }
                }
            });
        }

        if (Schema::hasTable('lead_type_histories')) {
            Schema::table('lead_type_histories', function (Blueprint $table) {
                if ($this->indexExists('lead_type_histories', 'lead_type_histories_lead_type_created_index')) {
                    $table->dropIndex('lead_type_histories_lead_type_created_index');
                }
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        try {
            $sm = Schema::getConnection()->getSchemaBuilder();
            if (method_exists($sm, 'getIndexListing')) {
                return in_array($index, $sm->getIndexListing($table), true);
            }
        } catch (\Throwable) {
            // Fall through to information_schema / raw check below.
        }

        try {
            $dbName = Schema::getConnection()->getDatabaseName();
            $row = Schema::getConnection()->selectOne(
                'SELECT 1 AS ok FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
                [$dbName, $table, $index]
            );

            return $row !== null;
        } catch (\Throwable) {
            return false;
        }
    }
};
