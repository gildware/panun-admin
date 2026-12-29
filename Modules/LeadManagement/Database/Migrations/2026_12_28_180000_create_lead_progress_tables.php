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
        if (! Schema::hasTable('lead_progress')) {
            Schema::create('lead_progress', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lead_id')->unique();
                $table->string('step', 32)->default('new')->index();
                $table->timestamp('step_started_at')->nullable();
                $table->string('next_action', 32)->nullable();
                $table->string('waiting_on', 16)->nullable();
                $table->string('urgency', 16)->nullable();
                $table->string('discussion_mode', 24)->nullable();
                $table->string('discussion_provider_id', 64)->nullable();
                $table->string('discussion_provider_name')->nullable();
                $table->decimal('quoted_price', 12, 2)->nullable();
                $table->decimal('customer_budget', 12, 2)->nullable();
                $table->boolean('budget_unknown')->default(false);
                $table->string('price_component', 24)->nullable();
                $table->boolean('price_agreed')->default(false);
                $table->string('advance_status', 24)->default('not_asked')->index();
                $table->string('advance_note', 500)->nullable();
                $table->string('waiver_requested_by', 64)->nullable();
                $table->timestamp('waiver_requested_at')->nullable();
                $table->string('waiver_decided_by', 64)->nullable();
                $table->timestamp('waiver_decided_at')->nullable();
                $table->string('outcome', 24)->nullable()->index();
                $table->string('closed_from_step', 32)->nullable();
                $table->timestamp('closed_at')->nullable()->index();
                $table->string('closed_by', 64)->nullable();
                $table->unsignedBigInteger('cancel_reason_id')->nullable();
                $table->unsignedBigInteger('cancel_option_id')->nullable();
                $table->text('ai_summary')->nullable();
                $table->json('ai_facts')->nullable();
                $table->string('ai_fingerprint', 64)->nullable();
                $table->timestamp('ai_updated_at')->nullable();
                $table->timestamp('ai_checked_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lead_step_events')) {
            Schema::create('lead_step_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lead_id')->index();
                $table->string('kind', 16)->default('step');
                $table->string('step', 32)->nullable();
                $table->string('title');
                $table->string('note', 1000)->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamp('due_at')->nullable();
                $table->string('status', 16)->default('open');
                $table->timestamp('reminded_at')->nullable();
                $table->string('actor_id', 64)->nullable();
                $table->timestamps();
                $table->index(['kind', 'step']);
            });
        }

        if (! Schema::hasTable('lead_provider_attempts')) {
            Schema::create('lead_provider_attempts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lead_id')->index();
                $table->string('provider_id', 64)->nullable()->index();
                $table->string('provider_name');
                $table->string('response', 16);
                $table->decimal('quote', 12, 2)->nullable();
                $table->string('note', 500)->nullable();
                $table->string('created_by', 64)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lead_contact_proofs')) {
            Schema::create('lead_contact_proofs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lead_id')->index();
                $table->string('channel', 24);
                $table->string('account', 100);
                $table->string('disk', 32);
                $table->string('path');
                $table->string('mime', 100)->nullable();
                $table->string('original_name')->nullable();
                $table->longText('extracted_text')->nullable();
                $table->unsignedTinyInteger('extract_attempts')->default(0);
                $table->string('created_by', 64)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lead_ai_reviews')) {
            Schema::create('lead_ai_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lead_id')->unique();
                $table->string('outcome', 24);
                $table->string('recorded_reason')->nullable();
                $table->string('cause', 32)->nullable()->index();
                $table->text('explanation')->nullable();
                $table->text('could_have_saved')->nullable();
                $table->json('evidence')->nullable();
                $table->json('flags')->nullable();
                $table->string('confidence', 8)->default('low');
                $table->boolean('mismatch')->default(false);
                $table->string('status', 16)->default('clear')->index();
                $table->string('reviewed_by', 64)->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_note', 500)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('lead_followups') && ! Schema::hasColumn('lead_followups', 'transcribe_attempts')) {
            Schema::table('lead_followups', function (Blueprint $table) {
                $table->unsignedTinyInteger('transcribe_attempts')->default(0);
            });
        }

        if (Schema::hasTable('lead_cancellation_reasons')) {
            if (! Schema::hasColumn('lead_cancellation_reasons', 'code')) {
                Schema::table('lead_cancellation_reasons', function (Blueprint $table) {
                    $table->string('code', 32)->nullable()->index();
                });
            }

            $now = now();
            DB::table('lead_cancellation_reasons')->whereNull('code')->where('is_active', true)
                ->update(['is_active' => false, 'code' => 'legacy', 'updated_at' => $now]);

            foreach (LeadProgressCatalog::REASONS as $code => $reason) {
                if (DB::table('lead_cancellation_reasons')->where('code', $code)->exists()) {
                    continue;
                }
                $id = DB::table('lead_cancellation_reasons')->insertGetId([
                    'name' => $reason['name'],
                    'description' => $reason['description'],
                    'followup_label' => LeadProgressCatalog::FOLLOWUP_LABEL,
                    'is_active' => true,
                    'code' => $code,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                foreach ($reason['options'] as $option) {
                    DB::table('lead_reason_followup_options')->insert([
                        'reason_type' => 'cancellation_reason',
                        'reason_id' => $id,
                        'name' => $option,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lead_cancellation_reasons', 'code')) {
            $ids = DB::table('lead_cancellation_reasons')->whereIn('code', array_keys(LeadProgressCatalog::REASONS))->pluck('id');
            DB::table('lead_reason_followup_options')->where('reason_type', 'cancellation_reason')->whereIn('reason_id', $ids)->delete();
            DB::table('lead_cancellation_reasons')->whereIn('id', $ids)->delete();
            DB::table('lead_cancellation_reasons')->where('code', 'legacy')->update(['is_active' => true]);
            Schema::table('lead_cancellation_reasons', function (Blueprint $table) {
                $table->dropIndex(['code']);
                $table->dropColumn('code');
            });
        }
        if (Schema::hasColumn('lead_followups', 'transcribe_attempts')) {
            Schema::table('lead_followups', fn (Blueprint $table) => $table->dropColumn('transcribe_attempts'));
        }
        foreach (['lead_ai_reviews', 'lead_contact_proofs', 'lead_provider_attempts', 'lead_step_events', 'lead_progress'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
