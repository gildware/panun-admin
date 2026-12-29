<?php

namespace Modules\ProviderManagement\Http\Controllers\Web\Admin;

use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\ProviderManagement\Entities\CustomerIncident;
use Modules\ProviderManagement\Services\BookingAdminFeedbackService;
use Modules\UserManagement\Entities\User;

class CustomerPerformanceController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly BookingAdminFeedbackService $feedbackService,
    ) {
    }

    public function storeBookingFeedback(Request $request): JsonResponse
    {
        $this->authorizeFeedbackWrite();

        $validated = $request->validate([
            'context_booking_id' => ['required', 'string', 'max:36'],
            'customer_id' => ['required', 'string', 'max:36'],
            'action_type' => ['required', Rule::in(['completed', 'cancelled', 'canceled', 'provider_changed'])],
            'incident_type' => ['required', Rule::in(['complaint', 'positive_feedback', 'non_complaint'])],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->feedbackService->storeCustomerFeedback($validated);
        } catch (ValidationException $e) {
            $status = collect($e->errors())->has('context_booking_id') ? 404 : 422;

            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Unable to store feedback',
                'errors' => $e->errors(),
            ], $status);
        }

        return response()->json(['message' => 'Feedback stored successfully'], 200);
    }

    public function updateFeedback(Request $request, int $incident): JsonResponse
    {
        $this->authorizeFeedbackWrite();

        $validated = $request->validate([
            'incident_type' => ['required', Rule::in(['complaint', 'positive_feedback', 'non_complaint'])],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $record = CustomerIncident::query()->findOrFail($incident);

        try {
            $this->feedbackService->updateCustomerIncident($record, $validated);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Unable to update feedback',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json(['message' => 'Feedback updated successfully'], 200);
    }

    public function skipBookingAdminFeedback(Request $request): JsonResponse
    {
        $this->authorizeFeedbackWrite();

        $validated = $request->validate([
            'booking_id' => ['required', 'string', Rule::exists('bookings', 'id')],
            'side' => ['required', Rule::in(['provider', 'customer'])],
        ]);

        $booking = \Modules\BookingModule\Entities\Booking::query()->findOrFail($validated['booking_id']);

        if (! $this->feedbackService->isTerminalBooking($booking)) {
            return response()->json(['message' => 'Feedback can only be skipped for completed or canceled bookings'], 422);
        }

        $column = $validated['side'] === 'provider'
            ? 'admin_provider_feedback_skipped_at'
            : 'admin_customer_feedback_skipped_at';

        if ($validated['side'] === 'provider' && empty($booking->provider_id)) {
            return response()->json(['message' => 'No provider on this booking'], 422);
        }

        if ($validated['side'] === 'customer' && empty($booking->customer_id)) {
            return response()->json(['message' => 'No customer on this booking'], 422);
        }

        $booking->forceFill([$column => now()])->save();

        return response()->json(['message' => 'OK'], 200);
    }

    public function updateManualStatus(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('customer_update');

        $validated = $request->validate([
            'customer_id' => ['required', 'string', 'max:36', Rule::exists('users', 'id')],
            'manual_status' => ['required', Rule::in(['active', 'suspended', 'blacklisted'])],
        ]);

        $customer = User::query()->inCustomerDirectory()->findOrFail($validated['customer_id']);
        $status = $validated['manual_status'];
        $suspendedUntil = $status === 'suspended' ? Carbon::now()->addDays(30) : null;

        DB::transaction(function () use ($customer, $status, $suspendedUntil) {
            $customer->manual_performance_status = $status;
            $customer->performance_suspended_until = $suspendedUntil;
            $customer->is_active = $status === 'blacklisted' ? 0 : 1;
            $customer->save();
            $customer->tokens()->update(['revoked' => true]);
        });

        if (! $request->expectsJson()) {
            return redirect()->back()->with('success', 'Customer performance status updated successfully');
        }

        return response()->json([
            'message' => 'Customer performance status updated successfully',
            'status' => $status,
            'suspended_until' => $suspendedUntil?->toDateTimeString(),
        ]);
    }

    private function authorizeFeedbackWrite(): void
    {
        abort_unless(
            auth()->user()?->can('booking_can_manage_status') || auth()->user()?->can('booking_edit'),
            403
        );
    }
}
