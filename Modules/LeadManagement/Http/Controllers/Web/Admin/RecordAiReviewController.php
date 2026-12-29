<?php

namespace Modules\LeadManagement\Http\Controllers\Web\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Services\RecordAiReviewService;

class RecordAiReviewController extends Controller
{
    public function lead(Lead $lead, RecordAiReviewService $reviews): JsonResponse
    {
        abort_unless(auth()->user()?->can('lead_update'), 403);
        if (! $reviews->enabled()) {
            return response()->json(['message' => 'AI is not configured.'], 422);
        }

        set_time_limit(300);

        try {
            $reviews->reviewLead($lead);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => $e->getMessage() ?: 'AI could not review this lead right now.'], 422);
        }

        return response()->json(['success' => true, 'message' => 'AI review updated.']);
    }

    public function booking(string $id, RecordAiReviewService $reviews): JsonResponse
    {
        abort_unless(auth()->user()?->can('booking_view'), 403);
        $booking = Booking::query()->findOrFail($id);
        if (! $reviews->enabled()) {
            return response()->json(['message' => 'AI is not configured.'], 422);
        }

        set_time_limit(300);

        try {
            $reviews->reviewBooking($booking);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => $e->getMessage() ?: 'AI could not review this booking right now.'], 422);
        }

        return response()->json(['success' => true, 'message' => 'AI review updated.']);
    }
}
