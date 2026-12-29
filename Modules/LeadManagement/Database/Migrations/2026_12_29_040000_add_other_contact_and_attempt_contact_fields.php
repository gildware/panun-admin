<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lead_contact_proofs')) {
            Schema::table('lead_contact_proofs', function (Blueprint $table) {
                if (! Schema::hasColumn('lead_contact_proofs', 'contacted_who')) {
                    $table->string('contacted_who', 150)->nullable()->after('lead_id');
                }
                if (! Schema::hasColumn('lead_contact_proofs', 'note')) {
                    $table->string('note', 500)->nullable()->after('account');
                }
            });
        }

        if (! Schema::hasTable('lead_provider_attempts')) {
            return;
        }

        Schema::table('lead_provider_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('lead_provider_attempts', 'contact_method')) {
                $table->string('contact_method', 16)->nullable()->after('call_status');
            }
            if (! Schema::hasColumn('lead_provider_attempts', 'followup_id')) {
                $table->unsignedBigInteger('followup_id')->nullable()->after('contact_method');
            }
            if (! Schema::hasColumn('lead_provider_attempts', 'superfone_call_id')) {
                $table->unsignedBigInteger('superfone_call_id')->nullable()->after('followup_id');
            }
            if (! Schema::hasColumn('lead_provider_attempts', 'proof_id')) {
                $table->unsignedBigInteger('proof_id')->nullable()->after('superfone_call_id');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('lead_contact_proofs')) {
            Schema::table('lead_contact_proofs', function (Blueprint $table) {
                foreach (['note', 'contacted_who'] as $column) {
                    if (Schema::hasColumn('lead_contact_proofs', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (! Schema::hasTable('lead_provider_attempts')) {
            return;
        }

        Schema::table('lead_provider_attempts', function (Blueprint $table) {
            foreach (['proof_id', 'superfone_call_id', 'followup_id', 'contact_method'] as $column) {
                if (Schema::hasColumn('lead_provider_attempts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
