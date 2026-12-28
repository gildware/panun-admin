<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_provider_leads')) {
            return;
        }
        Schema::table('whatsapp_provider_leads', function (Blueprint $table) {
            if (! Schema::hasColumn('whatsapp_provider_leads', 'crm_lead_id')) {
                $table->unsignedBigInteger('crm_lead_id')->nullable()->index();
            }
            if (! Schema::hasColumn('whatsapp_provider_leads', 'cancellation_reason')) {
                $table->text('cancellation_reason')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('whatsapp_provider_leads')) {
            return;
        }
        Schema::table('whatsapp_provider_leads', function (Blueprint $table) {
            if (Schema::hasColumn('whatsapp_provider_leads', 'crm_lead_id')) {
                $table->dropIndex(['crm_lead_id']);
                $table->dropColumn('crm_lead_id');
            }
            if (Schema::hasColumn('whatsapp_provider_leads', 'cancellation_reason')) {
                $table->dropColumn('cancellation_reason');
            }
        });
    }
};
