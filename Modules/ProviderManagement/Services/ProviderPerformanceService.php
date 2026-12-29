<?php

namespace Modules\ProviderManagement\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\ProviderManagement\Entities\ProviderIncident;

class ProviderPerformanceService
{
    public const INCIDENT_COMPLAINT = 'COMPLAINT';
    public const INCIDENT_NON_COMPLAINT = 'NON_COMPLAINT';
    public const INCIDENT_POSITIVE_FEEDBACK = 'POSITIVE_FEEDBACK';

    public const ACTION_COMPLETED = 'completed';
    public const ACTION_CANCELLED = 'cancelled';
    public const ACTION_PROVIDER_CHANGED = 'provider_changed';
    public const ACTION_REOPENED = 'reopened';

    public const COMPLAINT_TAGS = [
        'no_show',
        'no_response',
        'late_arrival',
        'bad_behaviour',
        'poor_service',
    ];

    public const NON_COMPLAINT_TAGS = [
        'provider_busy',
        'customer_request',
        'scheduling_issue',
        'no_feedback',
    ];

    public const POSITIVE_FEEDBACK_TAGS = [
        'positive_feedback',
        'successful_job',
    ];

    public const SERIOUS_COMPLAINT_TAGS = [
        'no_response',
        'late_arrival',
        'bad_behaviour',
        'poor_service',
    ];

    public function evaluateAndUpdateProviderPerformanceStatus(string $providerId): void
    {
        // New behavior: we only calculate and suggest actions.
        // Suspension/blacklist remains a manual admin action.
        $this->forgetProviderPerformanceCache($providerId);
        $this->getAggregatedProviderPerformanceMetrics([$providerId]);
    }

    public function forgetProviderPerformanceCache(string $providerId): void
    {
        $hash = sha1($providerId);
        Cache::forget('provider_perf_metrics:v2:1:'.$hash);
        Cache::forget('provider_perf_metrics:v2:0:'.$hash);
    }

    public function getAggregatedProviderPerformanceMetrics(array $providerIds, bool $includeBookingTotals = true): Collection
    {
        if (empty($providerIds)) {
            return collect();
        }

        $providerIds = array_values(array_unique($providerIds));
        sort($providerIds);
        $cacheKey = 'provider_perf_metrics:v2:'.($includeBookingTotals ? '1' : '0').':'.sha1(implode(',', $providerIds));

        return Cache::remember($cacheKey, 60, function () use ($providerIds, $includeBookingTotals) {
            return $this->computeAggregatedProviderPerformanceMetrics($providerIds, $includeBookingTotals);
        });
    }

    /**
     * True when bookings.provider_id is indexed. Without it, provider-list aggregates
     * full-scan bookings and the admin page appears hung.
     */
    public function bookingsProviderIdIndexExists(): bool
    {
        return Cache::remember('schema:bookings_provider_id_index', 300, function () {
            if (! Schema::hasTable('bookings')) {
                return false;
            }

            $database = Schema::getConnection()->getDatabaseName();
            $row = DB::selectOne(
                'SELECT 1 AS ok FROM information_schema.statistics
                 WHERE table_schema = ? AND table_name = ? AND index_name = ?
                 LIMIT 1',
                [$database, 'bookings', 'bookings_provider_id_index']
            );

            return $row !== null;
        });
    }

    /**
     * @param  array<int|string>  $providerIds
     */
    private function computeAggregatedProviderPerformanceMetrics(array $providerIds, bool $includeBookingTotals = true): Collection
    {
        $bookingTotals = $includeBookingTotals
            ? $this->terminalBookingCountsByProviderIds($providerIds)
            : [];

        // Incidents are indexed by provider_id and usually small per page of providers.
        // Keep PHP aggregation (correct JSON tag handling) instead of JSON_CONTAINS scans.
        $incidents = ProviderIncident::query()
            ->whereIn('provider_id', $providerIds)
            ->get(['provider_id', 'booking_id', 'action_type', 'incident_type', 'tags', 'score_delta']);

        $incidentGroups = $incidents->groupBy('provider_id');

        return collect($providerIds)->mapWithKeys(function ($providerId) use ($bookingTotals, $incidentGroups) {
            $rows = $incidentGroups->get($providerId, collect());

            $complaints = $rows
                ->filter(fn ($row) => $row->incident_type === self::INCIDENT_COMPLAINT)
                ->pluck('booking_id')
                ->unique()
                ->count();

            $noShow = $rows
                ->filter(fn ($row) => in_array('no_show', (array) ($row->tags ?? []), true))
                ->pluck('booking_id')
                ->unique()
                ->count();

            $lateArrival = $rows
                ->filter(fn ($row) => in_array('late_arrival', (array) ($row->tags ?? []), true))
                ->pluck('booking_id')
                ->unique()
                ->count();

            $poorService = $rows
                ->filter(fn ($row) => in_array('poor_service', (array) ($row->tags ?? []), true))
                ->pluck('booking_id')
                ->unique()
                ->count();

            $positiveFeedback = $rows
                ->filter(fn ($row) => $row->incident_type === self::INCIDENT_POSITIVE_FEEDBACK)
                ->pluck('booking_id')
                ->unique()
                ->count();

            $reopenedBookings = $rows
                ->filter(function ($row) {
                    if (($row->action_type ?? '') === self::ACTION_REOPENED) {
                        return true;
                    }
                    $t = (array) ($row->tags ?? []);

                    return in_array('reopened', $t, true);
                })
                ->pluck('booking_id')
                ->unique()
                ->count();

            $score = (int) $rows->sum(fn ($row) => (int) ($row->score_delta ?? 0));

            $totals = $bookingTotals[$providerId] ?? ['total' => 0, 'completed' => 0, 'cancelled' => 0];
            $bookingsCompleted = $totals['completed'];
            $bookingsCancelled = $totals['cancelled'];
            $suggestedAction = $this->suggestProviderAction($score, $complaints, $noShow, $bookingsCancelled);

            return [
                $providerId => (object) [
                    'provider_id' => $providerId,
                    'performance_score' => $score,
                    'bookings_count' => $totals['total'],
                    'bookings_completed_count' => $bookingsCompleted,
                    'bookings_cancelled_count' => $bookingsCancelled,
                    'jobs_completed_count' => $bookingsCompleted,
                    'complaints_count' => $complaints,
                    'no_show_count' => $noShow,
                    'late_arrival_count' => $lateArrival,
                    'poor_service_count' => $poorService,
                    'positive_feedback_count' => $positiveFeedback,
                    'reopened_bookings_count' => $reopenedBookings,
                    'suggested_action' => $suggestedAction,
                ],
            ];
        });
    }

    /**
     * @param  array<int|string>  $providerIds
     * @return array<string|int, array{total: int, completed: int, cancelled: int}>
     */
    private function terminalBookingCountsByProviderIds(array $providerIds): array
    {
        $defaults = [];
        foreach ($providerIds as $id) {
            $defaults[$id] = ['total' => 0, 'completed' => 0, 'cancelled' => 0];
        }

        $rows = Booking::query()
            ->whereIn('provider_id', $providerIds)
            ->selectRaw(
                'provider_id,
                COUNT(*) as total_count,
                SUM(CASE WHEN booking_status = ? THEN 1 ELSE 0 END) as completed_count,
                SUM(CASE WHEN booking_status IN (\'canceled\', \'refunded\') THEN 1 ELSE 0 END) as cancelled_count',
                [self::ACTION_COMPLETED]
            )
            ->groupBy('provider_id')
            ->get();

        foreach ($rows as $row) {
            $pid = $row->provider_id;
            if (array_key_exists($pid, $defaults)) {
                $defaults[$pid] = [
                    'total' => (int) $row->total_count,
                    'completed' => (int) $row->completed_count,
                    'cancelled' => (int) $row->cancelled_count,
                ];
            }
        }

        return $defaults;
    }

    public function suggestProviderAction(int $score, int $complaints, int $noShow, int $cancelled): string
    {
        if ($noShow >= 2 || $complaints >= 5 || $score <= -50) {
            return 'manual_blacklist_review';
        }

        if ($noShow >= 1 || $complaints >= 3 || $cancelled >= 5 || $score <= -20) {
            return 'manual_suspend_review';
        }

        if ($complaints >= 2 || $score < 0) {
            return 'monitor_closely';
        }

        return 'keep_active';
    }
}
