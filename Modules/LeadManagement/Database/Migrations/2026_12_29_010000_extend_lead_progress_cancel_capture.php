<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_progress')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            if (! Schema::hasColumn('lead_progress', 'quoted_by')) {
                $table->string('quoted_by', 32)->nullable();
            }
            if (! Schema::hasColumn('lead_progress', 'second_provider_checked')) {
                $table->boolean('second_provider_checked')->nullable();
            }
            if (! Schema::hasColumn('lead_progress', 'fee_type')) {
                $table->string('fee_type', 24)->nullable();
            }
            if (! Schema::hasColumn('lead_progress', 'fee_amount')) {
                $table->decimal('fee_amount', 12, 2)->nullable();
            }
            if (! Schema::hasColumn('lead_progress', 'competitor_name')) {
                $table->string('competitor_name', 120)->nullable();
            }
            if (! Schema::hasColumn('lead_progress', 'hours_to_first_contact')) {
                $table->decimal('hours_to_first_contact', 8, 2)->nullable();
            }
            if (! Schema::hasColumn('lead_progress', 'off_platform_contact')) {
                $table->boolean('off_platform_contact')->default(false)->index();
            }
            if (! Schema::hasColumn('lead_progress', 'customer_confirm_status')) {
                $table->string('customer_confirm_status', 24)->nullable()->index();
            }
            if (! Schema::hasColumn('lead_progress', 'customer_confirm_sent_at')) {
                $table->timestamp('customer_confirm_sent_at')->nullable();
            }
            if (! Schema::hasColumn('lead_progress', 'customer_confirm_note')) {
                $table->string('customer_confirm_note', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lead_progress')) {
            return;
        }

        Schema::table('lead_progress', function (Blueprint $table) {
            foreach ([
                'quoted_by',
                'second_provider_checked',
                'fee_type',
                'fee_amount',
                'competitor_name',
                'hours_to_first_contact',
                'off_platform_contact',
                'customer_confirm_status',
                'customer_confirm_sent_at',
                'customer_confirm_note',
            ] as $column) {
                if (Schema::hasColumn('lead_progress', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
