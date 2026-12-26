<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Tests\TestCase;

class LeadOpenStatusSqlFilterTest extends TestCase
{
    private LeadOpenStatusService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(LeadOpenStatusService::class);
        $this->ensureLeadTables();
    }

    public function test_sql_open_filter_matches_php_meta_for_common_cases(): void
    {
        $pendingCustomer = CustomerLeadStatus::query()->create([
            'name' => 'Pending',
            'base_type' => 'pending',
            'is_active' => true,
        ]);
        $bookedCustomer = CustomerLeadStatus::query()->create([
            'name' => 'Booked',
            'base_type' => 'completed',
            'is_active' => true,
        ]);
        $pendingProvider = ProviderLeadStatus::query()->create([
            'name' => 'Pending',
            'base_type' => 'pending',
            'is_active' => true,
        ]);
        $cancelledProvider = ProviderLeadStatus::query()->create([
            'name' => 'Cancelled',
            'base_type' => 'cancel',
            'is_active' => true,
        ]);

        $openUnknown = $this->makeLead(Lead::TYPE_UNKNOWN);
        $closedUnknown = $this->makeLead(Lead::TYPE_UNKNOWN, nonResponsive: true);
        $openCustomer = $this->makeLead(Lead::TYPE_CUSTOMER);
        LeadTypeHistory::query()->create([
            'lead_id' => $openCustomer->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => ['customer_lead_status_id' => $pendingCustomer->id],
        ]);
        $closedCustomer = $this->makeLead(Lead::TYPE_CUSTOMER);
        LeadTypeHistory::query()->create([
            'lead_id' => $closedCustomer->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => ['customer_lead_status_id' => $bookedCustomer->id],
        ]);
        $openProvider = $this->makeLead(Lead::TYPE_PROVIDER);
        LeadTypeHistory::query()->create([
            'lead_id' => $openProvider->id,
            'type' => Lead::TYPE_PROVIDER,
            'data' => ['provider_lead_status_id' => $pendingProvider->id],
        ]);
        $closedProvider = $this->makeLead(Lead::TYPE_PROVIDER);
        LeadTypeHistory::query()->create([
            'lead_id' => $closedProvider->id,
            'type' => Lead::TYPE_PROVIDER,
            'data' => ['provider_lead_status_id' => $cancelledProvider->id],
        ]);
        $invalid = $this->makeLead(Lead::TYPE_INVALID);
        $future = $this->makeLead(Lead::TYPE_FUTURE_CUSTOMER);

        $all = Lead::query()->orderBy('id')->get();
        $phpOpenIds = collect($this->service->buildLeadStatusMeta($all))
            ->filter(fn (array $m) => $m['is_open'])
            ->keys()
            ->sort()
            ->values()
            ->all();

        $sqlOpenQuery = Lead::query();
        $this->service->restrictQueryToOpenLeads($sqlOpenQuery);
        $sqlOpenIds = $sqlOpenQuery->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->assertSame($phpOpenIds, $sqlOpenIds);
        $this->assertContains((int) $openUnknown->id, $sqlOpenIds);
        $this->assertContains((int) $openCustomer->id, $sqlOpenIds);
        $this->assertContains((int) $openProvider->id, $sqlOpenIds);
        $this->assertNotContains((int) $closedUnknown->id, $sqlOpenIds);
        $this->assertNotContains((int) $closedCustomer->id, $sqlOpenIds);
        $this->assertNotContains((int) $closedProvider->id, $sqlOpenIds);
        $this->assertNotContains((int) $invalid->id, $sqlOpenIds);
        $this->assertNotContains((int) $future->id, $sqlOpenIds);

        $closedQuery = Lead::query();
        $this->service->applyOpenClosedFilter($closedQuery, 'closed');
        $closedIds = $closedQuery->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $closedCustomer->id, $closedIds);
        $this->assertContains((int) $invalid->id, $closedIds);
        $this->assertNotContains((int) $openCustomer->id, $closedIds);
    }

    public function test_later_status_wins_when_duplicate_rows_share_a_timestamp(): void
    {
        $pending = CustomerLeadStatus::query()->create([
            'name' => 'Pending',
            'base_type' => 'pending',
            'is_active' => true,
        ]);
        $cancelled = CustomerLeadStatus::query()->create([
            'name' => 'Cancelled',
            'base_type' => 'cancel',
            'is_active' => true,
        ]);

        $lead = $this->makeLead(Lead::TYPE_CUSTOMER);
        $savedAt = '2026-09-05 16:46:55';

        $closedRow = LeadTypeHistory::query()->create([
            'lead_id' => $lead->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => ['customer_lead_status_id' => $cancelled->id],
        ]);
        $stalePending = LeadTypeHistory::query()->create([
            'lead_id' => $lead->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => ['customer_lead_status_id' => $pending->id],
        ]);

        LeadTypeHistory::query()->whereKey($closedRow->id)->update([
            'created_at' => $savedAt,
            'updated_at' => '2026-09-10 11:07:57',
        ]);
        LeadTypeHistory::query()->whereKey($stalePending->id)->update([
            'created_at' => $savedAt,
            'updated_at' => $savedAt,
        ]);

        $current = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
        $this->assertSame((int) $closedRow->id, (int) $current?->id);

        $meta = $this->service->buildLeadStatusMeta(collect([$lead->fresh()]));
        $this->assertFalse($meta[(int) $lead->id]['is_open']);

        $openQuery = Lead::query();
        $this->service->restrictQueryToOpenLeads($openQuery);
        $this->assertNotContains((int) $lead->id, $openQuery->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    private function makeLead(string $type, bool $nonResponsive = false): Lead
    {
        return Lead::query()->create([
            'name' => 'Test '.$type,
            'phone_number' => '90000'.random_int(10000, 99999),
            'lead_type' => $type,
            'date_time_of_lead_received' => now(),
            'non_responsive_at' => $nonResponsive ? now() : null,
        ]);
    }

    private function ensureLeadTables(): void
    {
        Schema::dropIfExists('lead_type_histories');
        Schema::dropIfExists('customer_lead_statuses');
        Schema::dropIfExists('provider_lead_statuses');
        Schema::dropIfExists('leads');

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone_number');
            $table->string('lead_type', 64)->default('unknown');
            $table->dateTime('date_time_of_lead_received')->nullable();
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('non_responsive_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('lead_type_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('customer_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('provider_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }
}
