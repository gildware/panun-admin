<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bookings') || ! Schema::hasTable('booking_followups')) {
            return;
        }

        if (! Schema::hasColumn('bookings', 'customer_non_responsive_at')) {
            return;
        }

        $bookingIds = DB::table('bookings')
            ->whereNotNull('customer_non_responsive_at')
            ->pluck('id');

        if ($bookingIds->isEmpty()) {
            return;
        }

        $now = now();
        $note = 'Booking marked non-responsive';

        DB::table('booking_followups')
            ->whereIn('booking_id', $bookingIds)
            ->where('status', 'scheduled')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($now, $note) {
                foreach ($rows as $row) {
                    $remarks = trim((string) ($row->remarks ?? ''));
                    DB::table('booking_followups')
                        ->where('id', $row->id)
                        ->update([
                            'status' => 'cancelled',
                            'remarks' => $remarks === '' ? $note : $remarks.' | '.$note,
                            'updated_at' => $now,
                        ]);
                }
            });
    }

    public function down(): void
    {
        // Cancelled follow-ups are historical records and are not restored.
    }
};
