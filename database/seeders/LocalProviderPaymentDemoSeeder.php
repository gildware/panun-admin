<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local-only demo data for the admin provider payment tab ("How the net balance is calculated" View modals).
 *
 * Seed:   php artisan db:seed --class=LocalProviderPaymentDemoSeeder
 * Remove: PK_DEMO_CLEAN=1 php artisan db:seed --class=LocalProviderPaymentDemoSeeder
 *
 * Every row is tagged (bookings.readable_id "DEMO-…", ledger reference_note "[DEMO] …") so the clean run
 * removes exactly what was added.
 */
class LocalProviderPaymentDemoSeeder extends Seeder
{
    private const BOOKING_PREFIX = 'DEMO-';
    private const LEDGER_TAG = '[DEMO]';

    private const PROVIDER_IDS = [
        'd4f91c77-2f9f-4436-9c61-720f7ad9d9c3', // Kashmir Electricals
        '00949db2-df4f-40ed-b122-18ecee5e3e30', // Sopore Appliance Repair
        '1bd7d73a-a89c-4e44-87b1-cc3daf28121b', // Valley Plumbing Works
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LocalProviderPaymentDemoSeeder must not run in production.');
        }

        $this->clean();
        if (env('PK_DEMO_CLEAN')) {
            $this->command?->info('Demo payment data removed.');

            return;
        }

        $adminId = DB::table('users')->whereIn('user_type', ['super-admin', 'admin-employee'])->value('id');
        $seq = 1;

        foreach (self::PROVIDER_IDS as $i => $providerId) {
            $provider = DB::table('providers')->where('id', $providerId)->first(['id', 'zone_id']);
            if (! $provider) {
                $this->command?->warn("Provider {$providerId} not found, skipped.");
                continue;
            }

            $scale = 1 + $i * 0.5;
            // [days ago, total, payment_method, [[received_by, amount, paid_with], ...]]
            $bookings = [
                [20, 1000 * $scale, 'digital_payment', [['company', 1000 * $scale, 'digital']]],
                [15, 1500 * $scale, 'cash_after_service', [['provider', 1500 * $scale, 'cash_after_service']]],
                [10, 1200 * $scale, 'cash_after_service', [['company', 300 * $scale, 'digital'], ['provider', 900 * $scale, 'cash_after_service']]],
                [6, 800 * $scale, 'digital_payment', [['company', 800 * $scale, 'digital']]],
                [3, 2000 * $scale, 'cash_after_service', [['provider', 2000 * $scale, 'cash_after_service']]],
            ];

            foreach ($bookings as [$daysAgo, $total, $method, $receipts]) {
                $when = Carbon::now()->subDays($daysAgo)->setTime(11, 0);
                $bookingId = (string) Str::uuid();
                DB::table('bookings')->insert([
                    'id' => $bookingId,
                    'readable_id' => self::BOOKING_PREFIX . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT),
                    'provider_id' => $providerId,
                    'zone_id' => $provider->zone_id,
                    'booking_status' => 'completed',
                    'is_paid' => 1,
                    'payment_method' => $method,
                    'total_booking_amount' => round($total, 2),
                    'service_schedule' => $when,
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);
                foreach ($receipts as [$by, $amount, $paidWith]) {
                    DB::table('booking_partial_payments')->insert([
                        'id' => (string) Str::uuid(),
                        'booking_id' => $bookingId,
                        'paid_with' => $paidWith,
                        'paid_amount' => round($amount, 2),
                        'due_amount' => 0,
                        'received_by' => $by,
                        'created_at' => $when,
                        'updated_at' => $when,
                    ]);
                }
            }

            // Provider → company (collect amount) and company → provider (payout) ledger rows.
            $ledger = [
                [12, 'IN', 'collect_from_provider', null, 100 * $scale, 'Commission remitted in cash'],
                [4, 'IN', 'collect_from_provider', null, 150 * $scale, 'UPI commission payment'],
                [8, 'OUT', 'bank_transfer', 'provider_payout', 700 * $scale, 'Weekly payout'],
                [2, 'OUT', 'upi', 'provider_payout', 400 * $scale, 'Payout for online jobs'],
            ];
            foreach ($ledger as [$daysAgo, $type, $pm, $reason, $amount, $note]) {
                $when = Carbon::now()->subDays($daysAgo)->setTime(16, 30);
                DB::table('ledger_transactions')->insert([
                    'id' => (string) Str::uuid(),
                    'amount' => round($amount, 2),
                    'type' => $type,
                    'transaction_id' => 'TXN' . strtoupper(Str::random(8)),
                    'provider_id' => $providerId,
                    'payment_method' => $pm,
                    'reason' => $reason,
                    'date' => $when->toDateString(),
                    'received_by' => $type === 'IN' ? 'company' : null,
                    'reference_note' => self::LEDGER_TAG . ' ' . $note,
                    'created_by' => $adminId,
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);
            }
        }

        $this->command?->info('Demo payment data seeded for ' . count(self::PROVIDER_IDS) . ' providers.');
    }

    private function clean(): void
    {
        $bookingIds = DB::table('bookings')->where('readable_id', 'like', self::BOOKING_PREFIX . '%')->pluck('id');
        if ($bookingIds->isNotEmpty()) {
            DB::table('booking_partial_payments')->whereIn('booking_id', $bookingIds)->delete();
            DB::table('bookings')->whereIn('id', $bookingIds)->delete();
        }
        DB::table('ledger_transactions')->where('reference_note', 'like', self::LEDGER_TAG . '%')->delete();
    }
}
