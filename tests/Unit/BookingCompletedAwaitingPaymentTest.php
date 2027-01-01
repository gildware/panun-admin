<?php

namespace Tests\Unit;

use Modules\BookingModule\Entities\Booking;
use Tests\TestCase;

class BookingCompletedAwaitingPaymentTest extends TestCase
{
    public function test_detects_ongoing_booking_awaiting_payment(): void
    {
        $booking = new Booking([
            'booking_status' => 'ongoing',
            'awaiting_payment_at' => now(),
        ]);

        $this->assertTrue(booking_is_completed_awaiting_payment($booking));
        $this->assertFalse(booking_can_mark_completed_awaiting_payment($booking));
    }

    public function test_cannot_mark_awaiting_payment_when_already_flagged_or_not_ongoing(): void
    {
        $awaiting = new Booking([
            'booking_status' => 'ongoing',
            'provider_id' => 'provider-1',
            'awaiting_payment_at' => now(),
        ]);
        $accepted = new Booking([
            'booking_status' => 'accepted',
            'provider_id' => 'provider-1',
        ]);

        $this->assertFalse(booking_can_mark_completed_awaiting_payment($awaiting));
        $this->assertFalse(booking_can_mark_completed_awaiting_payment($accepted));
        $this->assertFalse(booking_is_completed_awaiting_payment($accepted));
    }

    public function test_cannot_mark_awaiting_payment_without_provider(): void
    {
        $booking = new Booking([
            'booking_status' => 'ongoing',
            'provider_id' => null,
        ]);

        $this->assertFalse(booking_can_mark_completed_awaiting_payment($booking));
    }

    public function test_awaiting_payment_booking_can_return_to_ongoing(): void
    {
        $booking = new Booking([
            'booking_status' => 'ongoing',
            'provider_id' => 'provider-1',
            'awaiting_payment_at' => now(),
        ]);

        $this->assertTrue(booking_admin_status_transition_allowed_for_booking($booking, 'ongoing', 'ongoing'));
        $this->assertSame('ongoing', $booking->booking_status);
        $this->assertTrue(booking_is_completed_awaiting_payment($booking));
    }

    public function test_plain_ongoing_booking_cannot_transition_to_ongoing(): void
    {
        $booking = new Booking([
            'booking_status' => 'ongoing',
            'provider_id' => 'provider-1',
        ]);

        $this->assertFalse(booking_admin_status_transition_allowed_for_booking($booking, 'ongoing', 'ongoing'));
        $this->assertSame(['on_hold', 'completed'], booking_admin_allowed_next_statuses('ongoing'));
    }
}
