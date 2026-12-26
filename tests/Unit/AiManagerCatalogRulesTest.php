<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\AiManager\AiManagerCatalogRules;
use Tests\TestCase;

class AiManagerCatalogRulesTest extends TestCase
{
    public function test_booking_unassigned_detects_active_booking_without_assignee(): void
    {
        Schema::dropIfExists('bookings');
        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->uuid('assignee_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\DB::table('bookings')->insert([
            'id' => '11111111-1111-1111-1111-111111111111',
            'readable_id' => 'TEST-1',
            'assignee_id' => null,
            'booking_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rule = config('ai_manager.rules')['booking.unassigned'];
        $drafts = app(AiManagerCatalogRules::class)->detect('booking.unassigned', $rule);

        $this->assertCount(1, $drafts);
        $this->assertSame('booking.unassigned', $drafts[0]->ruleKey);
        $this->assertSame('11111111-1111-1111-1111-111111111111', $drafts[0]->entityId);
    }
}
