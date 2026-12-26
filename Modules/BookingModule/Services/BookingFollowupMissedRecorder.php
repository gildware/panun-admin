<?php

namespace Modules\BookingModule\Services;

use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;

/**
 * Persist "follow-up missed" for open bookings once the due time has passed.
 * Does not run for completed / canceled / refunded bookings, or non-responsive bookings
 * (follow-ups are no longer required).
 */
class BookingFollowupMissedRecorder
{
    public function recordOverdueMisses(int $chunkSize = 100): int
    {
        $recorded = 0;

        BookingFollowup::query()
            ->where('status', 'scheduled')
            ->whereNotNull('date')
            ->where('date', '<=', now())
            ->orderBy('id')
            ->chunkById($chunkSize, function ($followups) use (&$recorded) {
                $bookingIds = $followups->pluck('booking_id')->unique()->filter()->values();
                if ($bookingIds->isEmpty()) {
                    return;
                }

                $openBookingIds = Booking::query()
                    ->whereIn('id', $bookingIds)
                    ->eligibleForScheduledFollowups()
                    ->pluck('id')
                    ->all();

                if ($openBookingIds === []) {
                    return;
                }

                $openLookup = array_fill_keys($openBookingIds, true);

                foreach ($followups as $followup) {
                    if (! isset($openLookup[(string) $followup->booking_id])) {
                        continue;
                    }

                    if (BookingAuditLogger::recordFollowupMissedIfPast(
                        (string) $followup->booking_id,
                        $followup->date,
                        now(),
                        $followup->for
                    )) {
                        $recorded++;
                        $this->notifyOwner((string) $followup->booking_id, (string) $followup->for);
                    }
                }
            });

        return $recorded;
    }

    private function notifyOwner(string $bookingId, string $party): void
    {
        $booking = Booking::query()->find($bookingId);
        if (! $booking) {
            return;
        }

        $title = 'Booking follow-up missed';
        $body = trim(($booking->readable_id ? $booking->readable_id.' · ' : '').ucfirst($party).' follow-up was due and has not been logged.');
        $url = route('admin.booking.details', $booking->id);
        $inbox = app(\Modules\AdminModule\Services\AdminInboxNotificationService::class);

        $ownerId = trim((string) ($booking->assignee_id ?? ''));
        if ($ownerId !== '' && $ownerId !== '0') {
            $inbox->notifyUser(
                $ownerId,
                \Modules\AdminModule\Entities\UserNotification::TYPE_BOOKING,
                $title,
                $body,
                $url,
                'booking_followup_missed',
                $bookingId.':'.$party,
            );

            return;
        }

        $inbox->notifyAllAdmins(
            \Modules\AdminModule\Entities\UserNotification::TYPE_BOOKING,
            $title,
            $body,
            $url,
            'booking_followup_missed',
            $bookingId.':'.$party,
        );
    }
}
