<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Services\SuperfoneCallExcelExport;
use Tests\TestCase;

class SuperfoneCallMatchFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('superfone_calls');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('bookings');

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('customer_phone')->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('provider_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_id')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->timestamp('wrapup_required_at')->nullable();
            $table->timestamp('wrapup_completed_at')->nullable();
            $table->text('wrapup_skip_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('leads')->insert([
            ['id' => 1, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            ['id' => 2, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()],
        ]);
        DB::table('bookings')->insert([
            ['id' => 'booking-live', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            ['id' => 'booking-gone', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()],
        ]);
        DB::table('superfone_calls')->insert([
            $this->callRow(1, '9622922905', 1, null, now(), now(), null),
            $this->callRow(2, '9622922905', 2, null, now(), null, null),
            $this->callRow(3, '9622922905', null, 'booking-live', now(), now(), ''),
            $this->callRow(4, '9622922905', null, 'booking-gone', now(), null, null),
            $this->callRow(5, '9622922905', null, null, now(), now(), 'Wrong number — Misdialed'),
            $this->callRow(6, '9622922905', 1, null, null, null, null),
            $this->callRow(7, '9622922905', null, null, now(), null, null, 'provider-1'),
        ]);
    }

    public function test_unmatched_filter_includes_calls_whose_lead_or_booking_was_deleted(): void
    {
        $ids = $this->idsFor(['q' => '9622922905', 'matched' => 'no']);

        $this->assertSame([2, 4, 7], $ids);
    }

    public function test_provider_only_call_stays_unmatched_until_wrapup_is_finished(): void
    {
        $this->assertSame([2, 4, 7], $this->idsFor(['q' => '9622922905', 'matched' => 'no']));
        $this->assertSame([5], $this->idsFor(['q' => '9622922905', 'wrapup' => 'not_relevant']));
        $this->assertNotContains(5, $this->idsFor(['q' => '9622922905', 'matched' => 'no']));
        $this->assertNotContains(7, $this->idsFor(['q' => '9622922905', 'matched' => 'yes']));
    }

    public function test_matched_filter_keeps_only_calls_with_a_live_lead_or_booking(): void
    {
        $ids = $this->idsFor(['q' => '9622922905', 'matched' => 'yes']);

        $this->assertSame([1, 3, 6], $ids);
    }

    public function test_wrapup_filter_splits_pending_wrapped_not_relevant_and_not_required(): void
    {
        $this->assertSame([2, 4, 7], $this->idsFor(['q' => '9622922905', 'wrapup' => 'pending']));
        $this->assertSame([1, 3], $this->idsFor(['q' => '9622922905', 'wrapup' => 'wrapped']));
        $this->assertSame([5], $this->idsFor(['q' => '9622922905', 'wrapup' => 'not_relevant']));
        $this->assertSame([6], $this->idsFor(['q' => '9622922905', 'wrapup' => 'not_required']));
    }

    /**
     * @param  array<string, string>  $input
     * @return list<int>
     */
    private function idsFor(array $input): array
    {
        return app(SuperfoneCallExcelExport::class)
            ->query(Request::create('/', 'GET', $input))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function callRow(
        int $id,
        string $phone,
        ?int $leadId,
        ?string $bookingId,
        mixed $wrapupRequiredAt = null,
        mixed $wrapupCompletedAt = null,
        ?string $wrapupSkipReason = null,
        ?string $providerId = null,
    ): array {
        return [
            'id' => $id,
            'customer_phone' => $phone,
            'customer_phone_digits' => $phone,
            'provider_id' => $providerId,
            'lead_id' => $leadId,
            'booking_id' => $bookingId,
            'started_at' => now(),
            'wrapup_required_at' => $wrapupRequiredAt,
            'wrapup_completed_at' => $wrapupCompletedAt,
            'wrapup_skip_reason' => $wrapupSkipReason,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ];
    }
}
