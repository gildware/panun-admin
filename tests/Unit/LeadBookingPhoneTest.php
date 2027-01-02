<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Support\LeadBookingPhone;
use Tests\TestCase;

class LeadBookingPhoneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureTables();
    }

    public function test_foreign_lead_needs_an_indian_number_until_one_is_saved(): void
    {
        $lead = $this->lead('971585788217');

        $this->assertTrue(LeadBookingPhone::needsIndianNumber($lead));
        $this->assertNull(LeadBookingPhone::indianNumber($lead));

        LeadBookingPhone::saveIndianNumber($lead, '9876543210');

        $this->assertFalse(LeadBookingPhone::needsIndianNumber($lead->fresh()));
        $this->assertSame('9876543210', LeadBookingPhone::customerPhone($lead->fresh()));
        $this->assertSame('971585788217', $lead->fresh()->phone_number);
    }

    public function test_indian_lead_uses_its_own_mobile(): void
    {
        $lead = $this->lead('9876543210');

        $this->assertFalse(LeadBookingPhone::needsIndianNumber($lead));
        $this->assertSame('9876543210', LeadBookingPhone::customerPhone($lead));
    }

    public function test_save_rejects_a_non_indian_number(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LeadBookingPhone::saveIndianNumber($this->lead('966548613184'), '12345');
    }

    private function lead(string $phone): Lead
    {
        $lead = Lead::query()->create([
            'name' => 'Foreign booking lead',
            'phone_number' => $phone,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => 'off',
            'date_time_of_lead_received' => now(),
        ]);

        LeadTypeHistory::query()->create([
            'lead_id' => $lead->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => ['customer_lead_status_id' => 1],
        ]);

        return $lead->fresh();
    }

    private function ensureTables(): void
    {
        foreach (['lead_type_histories', 'leads'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type', 64)->default('customer');
            $table->string('hunting_status', 32)->default('off');
            $table->timestamp('date_time_of_lead_received')->nullable();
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
    }
}
