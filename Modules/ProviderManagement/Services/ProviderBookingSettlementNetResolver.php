<?php

namespace Modules\ProviderManagement\Services;

use Illuminate\Support\Facades\DB;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingRepeat;
use Modules\TransactionModule\Entities\LedgerTransaction;

/**
 * Resolves booking settlement net (with manual ledger adjustments) for provider payment tab / WhatsApp context.
 */
class ProviderBookingSettlementNetResolver
{
    /**
     * @return array{booking_settlement_net: float, booking_settlement_net_before_ledger: float, ledger_manual_totals: array<string, float>}
     */
    public function resolveForProviderId(string $providerId): array
    {
        return $this->resolveManyForProviderIds([$providerId])[$providerId];
    }

    /**
     * Batch settlement nets for many providers in a small fixed set of queries.
     * Used by pending-provider-balances and any listing that would otherwise N+1 resolveForProviderId.
     *
     * @param  list<string>  $providerIds
     * @return array<string, array{booking_settlement_net: float, booking_settlement_net_before_ledger: float, ledger_manual_totals: array{payout_out_total: float, collect_in_total: float}}>
     */
    public function resolveManyForProviderIds(array $providerIds): array
    {
        $providerIds = array_values(array_unique(array_filter(array_map('strval', $providerIds))));
        $emptyLedger = ['payout_out_total' => 0.0, 'collect_in_total' => 0.0];
        $result = [];
        foreach ($providerIds as $providerId) {
            $result[$providerId] = [
                'booking_settlement_net' => 0.0,
                'booking_settlement_net_before_ledger' => 0.0,
                'ledger_manual_totals' => $emptyLedger,
            ];
        }

        if ($providerIds === []) {
            return $result;
        }

        $providerBookings = DB::table('bookings')
            ->whereIn('provider_id', $providerIds)
            ->get(['id', 'provider_id']);
        $bookingProviderMap = [];
        foreach ($providerBookings as $row) {
            $bookingProviderMap[(string) $row->id] = (string) $row->provider_id;
        }
        $allBookingIds = array_keys($bookingProviderMap);

        // Shared once per request: avoids scanning booking_repeats once per provider.
        $bookingIdsWithRepeats = DB::table('booking_repeats')
            ->whereNotNull('booking_id')
            ->distinct()
            ->pluck('booking_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        if ($allBookingIds !== []) {
            $subscriptionIds = DB::table('subscription_booking_types')
                ->where('type', 'subscription')
                ->whereIn('booking_id', $allBookingIds)
                ->pluck('booking_id')
                ->map(fn ($id) => (string) $id)
                ->all();
            booking_request_cache(
                'subscription_booking_id_set',
                static fn () => array_fill_keys($subscriptionIds, true)
            );
        }

        $oneTimeQuery = DB::table('bookings')
            ->whereIn('provider_id', $providerIds)
            ->where(function ($q) {
                provider_payment_tab_one_time_revenue_bookings_inner($q);
            });
        if ($bookingIdsWithRepeats !== []) {
            $oneTimeQuery->whereNotIn('id', $bookingIdsWithRepeats);
        }
        $oneTimeIds = $oneTimeQuery->pluck('id')->map(fn ($id) => (string) $id)->all();

        $oneTimeBookings = $oneTimeIds === []
            ? collect()
            : Booking::query()
                ->whereIn('id', $oneTimeIds)
                ->with(['extra_services', 'booking_partial_payments', 'details_amounts'])
                ->get();

        $completedRepeatIds = $allBookingIds === []
            ? collect()
            : DB::table('booking_repeats')
                ->where('booking_status', 'completed')
                ->whereIn('booking_id', $allBookingIds)
                ->pluck('id');

        $repeats = $completedRepeatIds->isEmpty()
            ? collect()
            : BookingRepeat::query()
                ->whereIn('id', $completedRepeatIds)
                ->with([
                    'extra_services',
                    'details_amounts',
                    'booking.extra_services',
                    'booking.booking_partial_payments',
                    'booking.details_amounts',
                ])
                ->get();

        $oneTimeByProvider = $oneTimeBookings->groupBy(fn (Booking $b) => (string) $b->provider_id);
        $repeatsByProvider = $repeats->groupBy(function (BookingRepeat $repeat) use ($bookingProviderMap) {
            $parentId = (string) $repeat->booking_id;
            if (isset($bookingProviderMap[$parentId])) {
                return $bookingProviderMap[$parentId];
            }

            return (string) ($repeat->booking?->provider_id ?? '');
        });

        $ledgerByProvider = $this->ledgerTotalsByProviderIds($providerIds);

        foreach ($providerIds as $providerId) {
            $aggregate = aggregate_provider_booking_settlement_net_for_completed_jobs(
                $oneTimeByProvider->get($providerId, collect()),
                $repeatsByProvider->get($providerId, collect()),
            );

            $ledger = $ledgerByProvider[$providerId] ?? $emptyLedger;
            $before = (float) $aggregate['settlement_net'];
            $net = round($before - $ledger['payout_out_total'] + $ledger['collect_in_total'], 2);

            $result[$providerId] = [
                'booking_settlement_net' => $net,
                'booking_settlement_net_before_ledger' => $before,
                'ledger_manual_totals' => $ledger,
            ];
        }

        return $result;
    }

    /**
     * @param  list<string>  $providerIds
     * @return array<string, array{payout_out_total: float, collect_in_total: float}>
     */
    protected function ledgerTotalsByProviderIds(array $providerIds): array
    {
        $empty = [];
        foreach ($providerIds as $providerId) {
            $empty[$providerId] = ['payout_out_total' => 0.0, 'collect_in_total' => 0.0];
        }

        if ($providerIds === []) {
            return $empty;
        }

        $payouts = LedgerTransaction::query()
            ->selectRaw('provider_id, SUM(amount) as total')
            ->whereIn('provider_id', $providerIds)
            ->where('type', LedgerTransaction::TYPE_OUT)
            ->where('reason', LedgerTransaction::REASON_PROVIDER_PAYOUT)
            ->groupBy('provider_id')
            ->pluck('total', 'provider_id');

        $collects = LedgerTransaction::query()
            ->selectRaw('provider_id, SUM(amount) as total')
            ->whereIn('provider_id', $providerIds)
            ->where('type', LedgerTransaction::TYPE_IN)
            ->where(function ($c) {
                $c->where('payment_method', 'collect_from_provider')
                    ->orWhereNull('booking_id');
            })
            ->groupBy('provider_id')
            ->pluck('total', 'provider_id');

        foreach ($providerIds as $providerId) {
            $empty[$providerId] = [
                'payout_out_total' => round((float) ($payouts[$providerId] ?? 0), 2),
                'collect_in_total' => round((float) ($collects[$providerId] ?? 0), 2),
            ];
        }

        return $empty;
    }
}
