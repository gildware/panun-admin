<?php

namespace Modules\ProviderManagement\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingRepeat;
use Modules\ProviderManagement\Entities\CustomerIncident;
use Modules\ProviderManagement\Entities\CustomerIncidentRevision;
use Modules\ProviderManagement\Entities\ProviderIncident;
use Modules\ProviderManagement\Entities\ProviderIncidentRevision;

class BookingAdminFeedbackService
{
    public const SOURCE_STAFF = 'staff';
    public const SOURCE_SYSTEM = 'system';

    public const SYSTEM_TAGS = [
        'reopened',
        'loss_making_booking',
    ];

    public function __construct(
        private readonly FeedbackScoreConfigService $feedbackScoreConfigService,
        private readonly ProviderPerformanceService $performanceService,
    ) {
    }

    public function isTerminalBooking(Booking $booking): bool
    {
        return in_array($booking->booking_status ?? '', ['completed', 'canceled'], true);
    }

    public function expectedProviderActionType(Booking $booking): ?string
    {
        return match ($booking->booking_status ?? '') {
            'completed' => ProviderPerformanceService::ACTION_COMPLETED,
            'canceled' => ProviderPerformanceService::ACTION_CANCELLED,
            default => null,
        };
    }

    public function expectedCustomerActionType(Booking $booking): ?string
    {
        return $this->expectedProviderActionType($booking);
    }

    public function providerFeedbackResolved(Booking $booking): bool
    {
        if (! $this->isTerminalBooking($booking)) {
            return true;
        }

        if (! empty($booking->admin_provider_feedback_skipped_at)) {
            return true;
        }

        if (empty($booking->provider_id)) {
            return true;
        }

        $expected = $this->expectedProviderActionType($booking);
        if ($expected === null) {
            return true;
        }

        return ProviderIncident::query()
            ->where('booking_id', $booking->id)
            ->where('provider_id', $booking->provider_id)
            ->where('source', self::SOURCE_STAFF)
            ->where(function ($q) use ($expected) {
                $q->where('action_type', $expected);
                if ($expected === ProviderPerformanceService::ACTION_CANCELLED) {
                    $q->orWhere('action_type', 'canceled');
                }
            })
            ->exists();
    }

    public function customerFeedbackResolved(Booking $booking): bool
    {
        if (! $this->isTerminalBooking($booking)) {
            return true;
        }

        if (! empty($booking->admin_customer_feedback_skipped_at)) {
            return true;
        }

        if (empty($booking->customer_id)) {
            return true;
        }

        $expected = $this->expectedCustomerActionType($booking);
        if ($expected === null) {
            return true;
        }

        return CustomerIncident::query()
            ->where('booking_id', $booking->id)
            ->where('customer_id', $booking->customer_id)
            ->where('source', self::SOURCE_STAFF)
            ->where(function ($q) use ($expected) {
                $q->where('action_type', $expected);
                if ($expected === ProviderPerformanceService::ACTION_CANCELLED) {
                    $q->orWhere('action_type', 'canceled');
                }
            })
            ->exists();
    }

    public function resolveBooking(string $contextBookingId): ?Booking
    {
        $booking = Booking::query()->where('id', $contextBookingId)->first();
        if ($booking) {
            return $booking;
        }

        $bookingRepeat = BookingRepeat::query()
            ->with('booking')
            ->where('id', $contextBookingId)
            ->first();

        return $bookingRepeat?->booking;
    }

    /**
     * @param  array{context_booking_id: string, provider_id: string, action_type: string, incident_type: string, tags?: array<int, string>|null, notes?: string|null}  $payload
     */
    public function storeProviderFeedback(array $payload): ProviderIncident
    {
        $booking = $this->resolveBooking($payload['context_booking_id']);
        if (! $booking) {
            throw ValidationException::withMessages(['context_booking_id' => 'Booking not found']);
        }

        $actionType = $this->normalizeActionType($payload['action_type']);
        $this->assertProviderBelongsToBooking($booking, $payload['provider_id'], $actionType);
        $this->assertActionAllowed($booking, $actionType);

        [$incidentType, $feedbackType, $tags, $scoreDelta] = $this->normalizeStaffPayload(
            FeedbackScoreConfigService::ENTITY_PROVIDER,
            $payload
        );

        return DB::transaction(function () use ($booking, $payload, $actionType, $incidentType, $tags, $scoreDelta) {
            $incident = ProviderIncident::query()->firstOrNew([
                'booking_id' => $booking->id,
                'provider_id' => $payload['provider_id'],
                'action_type' => $actionType,
                'source' => self::SOURCE_STAFF,
            ]);

            if ($incident->exists) {
                $this->writeProviderRevision($incident);
            }

            $incident->fill([
                'incident_type' => $incidentType,
                'tags' => $tags,
                'score_delta' => $scoreDelta,
                'notes' => $payload['notes'] ?? null,
                'created_by' => $incident->created_by ?: auth()->id(),
            ]);
            $incident->save();

            $this->performanceService->forgetProviderPerformanceCache((string) $payload['provider_id']);
            $this->performanceService->evaluateAndUpdateProviderPerformanceStatus((string) $payload['provider_id']);

            return $incident;
        });
    }

    /**
     * @param  array{context_booking_id: string, customer_id: string, action_type: string, incident_type: string, tags?: array<int, string>|null, notes?: string|null}  $payload
     */
    public function storeCustomerFeedback(array $payload): CustomerIncident
    {
        $booking = $this->resolveBooking($payload['context_booking_id']);
        if (! $booking) {
            throw ValidationException::withMessages(['context_booking_id' => 'Booking not found']);
        }

        if ((string) $booking->customer_id !== (string) $payload['customer_id']) {
            throw ValidationException::withMessages(['customer_id' => 'Customer does not match booking']);
        }

        $actionType = $this->normalizeActionType($payload['action_type']);
        $this->assertActionAllowed($booking, $actionType);

        [$incidentType, $feedbackType, $tags, $scoreDelta] = $this->normalizeStaffPayload(
            FeedbackScoreConfigService::ENTITY_CUSTOMER,
            $payload
        );

        return DB::transaction(function () use ($booking, $payload, $actionType, $incidentType, $tags, $scoreDelta) {
            $incident = CustomerIncident::query()->firstOrNew([
                'booking_id' => $booking->id,
                'customer_id' => $payload['customer_id'],
                'action_type' => $actionType,
                'source' => self::SOURCE_STAFF,
            ]);

            if ($incident->exists) {
                $this->writeCustomerRevision($incident);
            }

            $incident->fill([
                'incident_type' => $incidentType,
                'tags' => $tags,
                'score_delta' => $scoreDelta,
                'notes' => $payload['notes'] ?? null,
                'created_by' => $incident->created_by ?: auth()->id(),
            ]);
            $incident->save();

            return $incident;
        });
    }

    /**
     * @param  array{incident_type: string, tags?: array<int, string>|null, notes?: string|null}  $payload
     */
    public function updateProviderIncident(ProviderIncident $incident, array $payload): ProviderIncident
    {
        if (! $incident->isStaffFeedback()) {
            throw ValidationException::withMessages(['incident' => 'Automatic incidents cannot be edited']);
        }

        [$incidentType, $feedbackType, $tags, $scoreDelta] = $this->normalizeStaffPayload(
            FeedbackScoreConfigService::ENTITY_PROVIDER,
            $payload
        );

        return DB::transaction(function () use ($incident, $payload, $incidentType, $tags, $scoreDelta) {
            $this->writeProviderRevision($incident);
            $incident->fill([
                'incident_type' => $incidentType,
                'tags' => $tags,
                'score_delta' => $scoreDelta,
                'notes' => $payload['notes'] ?? null,
            ]);
            $incident->save();

            $this->performanceService->forgetProviderPerformanceCache((string) $incident->provider_id);
            $this->performanceService->evaluateAndUpdateProviderPerformanceStatus((string) $incident->provider_id);

            return $incident;
        });
    }

    /**
     * @param  array{incident_type: string, tags?: array<int, string>|null, notes?: string|null}  $payload
     */
    public function updateCustomerIncident(CustomerIncident $incident, array $payload): CustomerIncident
    {
        if (! $incident->isStaffFeedback()) {
            throw ValidationException::withMessages(['incident' => 'Automatic incidents cannot be edited']);
        }

        [$incidentType, $feedbackType, $tags, $scoreDelta] = $this->normalizeStaffPayload(
            FeedbackScoreConfigService::ENTITY_CUSTOMER,
            $payload
        );

        return DB::transaction(function () use ($incident, $payload, $incidentType, $tags, $scoreDelta) {
            $this->writeCustomerRevision($incident);
            $incident->fill([
                'incident_type' => $incidentType,
                'tags' => $tags,
                'score_delta' => $scoreDelta,
                'notes' => $payload['notes'] ?? null,
            ]);
            $incident->save();

            return $incident;
        });
    }

    public function normalizeActionType(string $actionType): string
    {
        $rawAction = $actionType === 'canceled' ? 'cancelled' : $actionType;

        return match ($rawAction) {
            'cancelled' => ProviderPerformanceService::ACTION_CANCELLED,
            'provider_changed' => ProviderPerformanceService::ACTION_PROVIDER_CHANGED,
            default => ProviderPerformanceService::ACTION_COMPLETED,
        };
    }

    /**
     * @return list<string>
     */
    public function manualTagKeys(string $entityType, string $feedbackType): array
    {
        return array_values(array_diff(
            $this->feedbackScoreConfigService->getAllowedTagKeys($entityType, $feedbackType),
            self::SYSTEM_TAGS
        ));
    }

    private function assertProviderBelongsToBooking(Booking $booking, string $providerId, string $actionType): void
    {
        if ((string) $booking->provider_id === (string) $providerId) {
            return;
        }

        $alreadyRecorded = ProviderIncident::query()
            ->where('booking_id', $booking->id)
            ->where('provider_id', $providerId)
            ->where('action_type', $actionType)
            ->exists();

        if ($alreadyRecorded) {
            return;
        }

        throw ValidationException::withMessages(['provider_id' => 'Provider does not match booking']);
    }

    private function assertActionAllowed(Booking $booking, string $actionType): void
    {
        if ($actionType === ProviderPerformanceService::ACTION_PROVIDER_CHANGED) {
            return;
        }

        if (! $this->isTerminalBooking($booking)) {
            throw ValidationException::withMessages(['action_type' => 'Feedback can only be saved for completed or canceled bookings']);
        }

        $expected = $this->expectedProviderActionType($booking);
        if ($expected !== null && $actionType !== $expected) {
            throw ValidationException::withMessages(['action_type' => 'Feedback outcome does not match the booking status']);
        }
    }

    /**
     * @param  array{incident_type: string, tags?: array<int, string>|null}  $payload
     * @return array{0: string, 1: string, 2: list<string>, 3: int}
     */
    private function normalizeStaffPayload(string $entityType, array $payload): array
    {
        $feedbackType = $payload['incident_type'];
        $incidentType = match ($feedbackType) {
            'complaint' => ProviderPerformanceService::INCIDENT_COMPLAINT,
            'positive_feedback' => ProviderPerformanceService::INCIDENT_POSITIVE_FEEDBACK,
            default => ProviderPerformanceService::INCIDENT_NON_COMPLAINT,
        };

        $tags = array_values(array_unique(array_filter($payload['tags'] ?? [])));
        $allowedTags = $this->manualTagKeys($entityType, $feedbackType);

        foreach ($tags as $tag) {
            if (! in_array($tag, $allowedTags, true)) {
                throw ValidationException::withMessages(['tags' => 'Invalid tag selection for incident type']);
            }
        }

        if (in_array($feedbackType, ['complaint', 'positive_feedback'], true) && $tags === []) {
            throw ValidationException::withMessages(['tags' => 'Select at least one tag']);
        }

        $scoreDelta = $this->feedbackScoreConfigService->calculateScoreDelta($entityType, $feedbackType, $tags);

        return [$incidentType, $feedbackType, $tags, $scoreDelta];
    }

    private function writeProviderRevision(ProviderIncident $incident): void
    {
        ProviderIncidentRevision::query()->create([
            'provider_incident_id' => $incident->id,
            'incident_type' => $incident->incident_type,
            'tags' => $incident->tags,
            'score_delta' => $incident->score_delta,
            'notes' => $incident->notes,
            'changed_by' => auth()->id(),
        ]);
    }

    private function writeCustomerRevision(CustomerIncident $incident): void
    {
        CustomerIncidentRevision::query()->create([
            'customer_incident_id' => $incident->id,
            'incident_type' => $incident->incident_type,
            'tags' => $incident->tags,
            'score_delta' => $incident->score_delta,
            'notes' => $incident->notes,
            'changed_by' => auth()->id(),
        ]);
    }
}
