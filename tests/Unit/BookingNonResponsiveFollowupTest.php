<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\BookingModule\Services\BookingFollowupService;
use Tests\TestCase;

class BookingNonResponsiveFollowupTest extends TestCase
{
    private BookingFollowupService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->dateTime('service_schedule')->nullable();
            $table->dateTime('customer_non_responsive_at')->nullable();
            $table->string('customer_non_responsive_by', 64)->nullable();
            $table->text('customer_non_responsive_remarks')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('booking_followups', function (Blueprint $table) {
            $table->id();
            $table->uuid('booking_id');
            $table->dateTime('date')->nullable();
            $table->string('reason')->nullable();
            $table->string('for')->nullable();
            $table->string('status')->nullable();
            $table->text('remarks')->nullable();
            $table->string('urgency')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();
        });

        $this->service = new BookingFollowupService;
        Carbon::setTestNow(Carbon::parse('2026-12-19 16:19:56'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_non_responsive_booking_does_not_require_followup(): void
    {
        $booking = $this->makeBooking();
        $this->assertTrue($booking->requiresMandatoryNextFollowup());

        $booking->customer_non_responsive_at = now();
        $this->assertFalse($booking->requiresMandatoryNextFollowup());
        $this->assertTrue($booking->isOpenBookingStatus());
    }

    public function test_marking_non_responsive_cancels_customer_and_provider_followups(): void
    {
        $booking = $this->makeBooking();
        $this->makeFollowup($booking, 'customer');
        $this->makeFollowup($booking, 'provider');

        Booking::withoutEvents(fn () => $this->service->markCustomerNonResponsive($booking, 'no answer', 'staff-1'));

        $booking->refresh();
        $this->assertTrue($booking->isCustomerNonResponsive());
        $this->assertSame(0, BookingFollowup::query()->where('booking_id', $booking->id)->where('status', 'scheduled')->count());
        $this->assertSame(2, BookingFollowup::query()->where('booking_id', $booking->id)->where('status', 'cancelled')->count());
        $this->assertFalse($booking->requiresMandatoryNextFollowup());
        $this->assertNull($this->service->nextScheduledFollowups($booking)['customer']);
        $this->assertNull($this->service->nextScheduledFollowups($booking)['provider']);
    }

    public function test_schedule_is_blocked_while_booking_is_non_responsive(): void
    {
        $booking = $this->makeBooking();
        Booking::withoutEvents(fn () => $this->service->markCustomerNonResponsive($booking, null, 'staff-1'));

        $this->expectException(\InvalidArgumentException::class);
        $this->service->schedule($booking->fresh(), now()->addDay(), 'provider');
    }

    public function test_reopen_schedules_customer_and_provider_followups_again(): void
    {
        $booking = $this->makeBooking();
        Booking::withoutEvents(function () use ($booking) {
            $this->service->markCustomerNonResponsive($booking, null, 'staff-1');
            $this->service->reopenCustomerNonResponsive($booking->fresh(), 'staff-1');
        });

        $booking->refresh();
        $this->assertFalse($booking->isCustomerNonResponsive());
        $this->assertTrue($booking->requiresMandatoryNextFollowup());
        $this->assertSame(2, BookingFollowup::query()->where('booking_id', $booking->id)->where('status', 'scheduled')->count());
    }

    public function test_followup_queue_scope_excludes_non_responsive_bookings(): void
    {
        $open = $this->makeBooking('open-booking');
        $closed = $this->makeBooking('nr-booking');
        Booking::withoutEvents(function () use ($closed) {
            $closed->customer_non_responsive_at = now();
            $closed->save();
        });

        $ids = Booking::query()->eligibleForScheduledFollowups()->pluck('id')->all();

        $this->assertContains($open->id, $ids);
        $this->assertNotContains($closed->id, $ids);
    }

    private function makeBooking(string $id = 'booking-1'): Booking
    {
        Booking::withoutEvents(function () use ($id) {
            $booking = new Booking;
            $booking->id = $id;
            $booking->readable_id = 'PKTEST';
            $booking->booking_status = 'ongoing';
            $booking->service_schedule = '2026-12-20 10:00:00';
            $booking->skipAutoCreatedFollowups = true;
            $booking->save();
        });

        return Booking::query()->findOrFail($id);
    }

    private function makeFollowup(Booking $booking, string $for): BookingFollowup
    {
        return BookingFollowup::query()->create([
            'booking_id' => $booking->id,
            'date' => '2026-12-22 16:05:00',
            'for' => $for,
            'status' => 'scheduled',
            'urgency' => 'medium',
        ]);
    }
}
