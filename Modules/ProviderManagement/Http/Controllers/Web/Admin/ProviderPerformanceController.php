<?php

namespace Modules\ProviderManagement\Http\Controllers\Web\Admin;

use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\ProviderManagement\Entities\Provider;
use Modules\ProviderManagement\Entities\ProviderIncident;
use Modules\ProviderManagement\Services\BookingAdminFeedbackService;

class ProviderPerformanceController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly BookingAdminFeedbackService $feedbackService,
    ) {
    }

    public function storeFeedback(Request $request): JsonResponse
    {
        $this->authorizeFeedbackWrite();

        $validated = $request->validate([
            'context_booking_id' => ['required', 'string', 'max:36'],
            'provider_id' => ['required', 'string', 'max:36'],
            'action_type' => ['required', Rule::in(['completed', 'cancelled', 'canceled', 'provider_changed'])],
            'incident_type' => ['required', Rule::in(['complaint', 'positive_feedback', 'non_complaint'])],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->feedbackService->storeProviderFeedback($validated);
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

        $record = ProviderIncident::query()->findOrFail($incident);

        try {
            $this->feedbackService->updateProviderIncident($record, $validated);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Unable to update feedback',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json(['message' => 'Feedback updated successfully'], 200);
    }

    public function updateManualStatus(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('provider_update');

        $validated = $request->validate([
            'provider_id' => ['required', 'string', 'max:36', Rule::exists('providers', 'id')],
            'manual_status' => ['required', Rule::in(['active', 'suspended', 'blacklisted'])],
        ]);

        $provider = Provider::query()->with('owner')->findOrFail($validated['provider_id']);
        $owner = $provider->owner;

        $status = $validated['manual_status'];
        $suspendedUntil = $status === 'suspended' ? Carbon::now()->addDays(30) : null;

        DB::transaction(function () use ($provider, $owner, $status, $suspendedUntil) {
            $provider->manual_performance_status = $status;
            $provider->performance_suspended_until = $suspendedUntil;

            if ($status === 'blacklisted') {
                $provider->is_suspended = 1;
                $provider->performance_status = 'blacklisted';
                $provider->is_active = 0;
            } elseif ($status === 'suspended') {
                $provider->is_suspended = 1;
                $provider->is_active = 1;
                $provider->performance_status = 'warning';
            } else {
                $provider->is_suspended = 0;
                $provider->is_active = 1;
                $provider->performance_status = 'active';
            }

            $provider->save();

            if ($owner) {
                if ($status === 'blacklisted') {
                    $owner->is_active = 0;
                } elseif ($status === 'active') {
                    $owner->is_active = 1;
                }

                $owner->manual_performance_status = $status;
                $owner->performance_suspended_until = $suspendedUntil;
                $owner->save();
                $owner->tokens()->update(['revoked' => true]);
            }
        });

        if (! $request->expectsJson()) {
            return redirect()->back()->with('success', 'Provider performance status updated successfully');
        }

        return response()->json([
            'message' => 'Provider performance status updated successfully',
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
