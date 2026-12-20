<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\BookingModule\Entities\SubscriptionBookingType;
use Modules\BusinessSettingsModule\Entities\PackageSubscriber;
use Modules\PaymentModule\Entities\Bonus;
use Modules\UserManagement\Entities\User;
use Modules\TransactionModule\Entities\Account;
use Modules\ProviderManagement\Entities\Provider;
use Modules\TransactionModule\Entities\Transaction;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingDetailsAmount;
use Modules\BookingModule\Entities\BookingPartialPayment;
use Modules\TransactionModule\Entities\LoyaltyPointTransaction;
use Modules\TransactionModule\Entities\LedgerTransaction;
use Modules\BookingModule\Services\AdminBookingDeletionService;

if (!function_exists('booking_amount_proportional_share')) {
    /**
     * Commission / provider splits use booking total as denominator; when service total is fully
     * discounted (total_booking_amount === 0), return 0 instead of dividing by zero.
     */
    function booking_amount_proportional_share(float $numerator, $booking_total): float
    {
        $total = (float) $booking_total;

        return $total > 0 ? $numerator / $total : 0.0;
    }
}

//============ Booking Place ============
if (!function_exists('placeBookingTransactionForDigitalPayment')) {
    function placeBookingTransactionForDigitalPayment($booking): void
    {
        if ($booking['payment_method'] == 'cash_after_service') {
            return;
        }

        $freshBooking = Booking::query()->with('booking_partial_payments')->find($booking['id'] ?? $booking->id);
        if (! $freshBooking) {
            return;
        }

        $receivedAmount = booking_digital_payment_ledger_amount($freshBooking);
        if ($receivedAmount <= 0) {
            return;
        }

        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        DB::transaction(function () use ($freshBooking, $admin_user_id, $receivedAmount) {
            $partial = ensure_booking_company_payment_partial_for_ledger(
                $freshBooking,
                $receivedAmount,
                $freshBooking->transaction_id ?? null
            );

            //Admin account update
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending += $receivedAmount;
            $account->save();

            //Admin transaction
            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $freshBooking['id'],
                'trx_type' => TRX_TYPE['booking_amount'],
                'company_flow' => Transaction::FLOW_IN,
                'debit' => 0,
                'credit' => $receivedAmount,
                'balance' => $account->balance_pending,
                'from_user_id' => $freshBooking->customer_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value'],
                'is_guest' => $freshBooking->is_guest
            ]);

            // Ledger IN: money received by company (digital/offline)
            ledger_record_in([
                'amount' => $receivedAmount,
                'transaction_id' => $freshBooking->transaction_id ?? null,
                'booking_id' => $freshBooking['id'],
                'payment_method' => $freshBooking['payment_method'] ?? 'digital_payment',
                'date' => now()->toDateString(),
                'received_by' => \Modules\TransactionModule\Entities\LedgerTransaction::RECEIVED_BY_COMPANY,
                'booking_partial_payment_id' => $partial?->id,
            ]);
        });
    }
}

if (!function_exists('placeBookingRepeatTransactionForDigitalPayment')) {
    function placeBookingRepeatTransactionForDigitalPayment($booking): void
    {
        if ($booking['payment_method'] != 'cash_after_service') {
            $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
            DB::transaction(function () use ($booking, $admin_user_id) {
                //Admin account update
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->balance_pending += $booking['total_booking_amount'];
                $account->save();

                //Admin transaction
                Transaction::create([
                    'ref_trx_id' => null,
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['booking_amount'],
                    'company_flow' => Transaction::FLOW_IN,
                    'debit' => 0,
                    'credit' => $booking['total_booking_amount'],
                    'balance' => $account->balance_pending,
                    'from_user_id' => $booking?->booking?->customer_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => null,
                    'to_user_account' => ACCOUNT_STATES[0]['value'],
                    'is_guest' => $booking->is_guest
                ]);
            });
        }
    }
}

if (!function_exists('placeBookingTransactionForPartialCas')) {
    /**
     * Admin (+balance_pending)
     * Customer (-wallet_balance)
     * @param $booking
     * @return void
     */
    function placeBookingTransactionForPartialCas($booking): void
    {
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $user_wallet_balance = User::find($booking->customer_id)?->wallet_balance;
        $paid_amount = cap_wallet_spend_for_single_transaction((float) $user_wallet_balance);

        DB::transaction(function () use ($booking, $admin_user_id, $paid_amount) {
            /** wallet partial */

            //Admin transaction
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending += $paid_amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['booking_amount'],
                'company_flow' => Transaction::FLOW_IN,
                'debit' => 0,
                'credit' => $paid_amount,
                'balance' => $account->balance_pending,
                'from_user_id' => $booking->customer_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value']
            ]);

            //customer transaction (wallet)
            $user = lock_customer_user_for_wallet((string) $booking['customer_id']);
            $user = debit_customer_wallet_or_fail($user, $paid_amount, (string) $booking['id']);

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => WALLET_TRX_TYPE['wallet_payment'],
                'company_flow' => Transaction::FLOW_NONE,
                'debit' => $paid_amount,
                'credit' => 0,
                'balance' => $user->wallet_balance,
                'from_user_id' => $booking->customer_id,
                'to_user_id' => $booking->customer_id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => wallet_transaction_booking_reference_note($booking),
            ]);
        });
    }
}

if (!function_exists('placeBookingTransactionForPartialDigital')) {
    /**
     * Admin (+balance_pending) [wallet payment]
     * Customer (-wallet_balance) [wallet payment]
     * Admin (+balance_pending) [digital payment]
     * @param $booking
     * @return void
     */
    function placeBookingTransactionForPartialDigital($booking): void
    {
        $freshBooking = Booking::query()->with('booking_partial_payments')->find($booking['id'] ?? $booking->id);
        if (! $freshBooking) {
            return;
        }

        $walletPaid = round((float) $freshBooking->booking_partial_payments
            ->where('paid_with', 'wallet')
            ->sum('paid_amount'), 2);

        $digitalPaid = round((float) $freshBooking->booking_partial_payments
            ->filter(fn ($partial) => ! in_array($partial->paid_with, ['wallet', 'cash_after_service'], true))
            ->sum('paid_amount'), 2);

        if ($freshBooking->booking_partial_payments->isEmpty()) {
            $userWalletBalance = (float) (User::find($freshBooking->customer_id)?->wallet_balance ?? 0);
            $grand = round((float) get_booking_total_amount($freshBooking), 2);
            $walletPaid = cap_wallet_spend_for_single_transaction(round(min($userWalletBalance, $grand), 2));
            $digitalPaid = round(max(0.0, $grand - $walletPaid), 2);
        } else {
            $walletPaid = cap_wallet_spend_for_single_transaction($walletPaid);
        }

        if ($walletPaid > 0 && wallet_spend_exceeds_per_transaction_limit($walletPaid)) {
            throw new \RuntimeException('wallet_max_spend_per_transaction');
        }

        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;

        $walletPartial = $freshBooking->booking_partial_payments
            ->where('paid_with', 'wallet')
            ->sortBy('created_at')
            ->first();
        $digitalPartial = $freshBooking->booking_partial_payments
            ->filter(fn ($partial) => ! in_array($partial->paid_with, ['wallet', 'cash_after_service'], true))
            ->sortBy('created_at')
            ->first();
        $digitalTransactionId = trim((string) ($freshBooking->transaction_id ?? '')) ?: null;

        DB::transaction(function () use (
            $freshBooking,
            $admin_user_id,
            $walletPaid,
            $digitalPaid,
            $walletPartial,
            $digitalPartial,
            $digitalTransactionId
        ) {
            $walletTransactionId = null;

            if ($walletPaid > 0) {
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->balance_pending += $walletPaid;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => null,
                    'booking_id' => $freshBooking['id'],
                    'trx_type' => TRX_TYPE['booking_amount'],
                    'company_flow' => Transaction::FLOW_IN,
                    'debit' => 0,
                    'credit' => $walletPaid,
                    'balance' => $account->balance_pending,
                    'from_user_id' => $freshBooking->customer_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => null,
                    'to_user_account' => ACCOUNT_STATES[0]['value'],
                ]);

                $user = lock_customer_user_for_wallet((string) $freshBooking['customer_id']);
                $user = debit_customer_wallet_or_fail($user, $walletPaid, (string) $freshBooking['id']);

                $walletTransaction = Transaction::create([
                    'ref_trx_id' => null,
                    'booking_id' => $freshBooking['id'],
                    'trx_type' => WALLET_TRX_TYPE['wallet_payment'],
                    'company_flow' => Transaction::FLOW_NONE,
                    'debit' => $walletPaid,
                    'credit' => 0,
                    'balance' => $user?->wallet_balance ?? 0,
                    'from_user_id' => $freshBooking->customer_id,
                    'to_user_id' => $freshBooking->customer_id,
                    'from_user_account' => null,
                    'to_user_account' => 'user_wallet',
                    'reference_note' => wallet_transaction_booking_reference_note($freshBooking),
                ]);
                $walletTransactionId = (string) $walletTransaction->id;

                ledger_record_in([
                    'amount' => $walletPaid,
                    'transaction_id' => $walletTransactionId,
                    'booking_id' => $freshBooking['id'],
                    'payment_method' => 'wallet_payment',
                    'date' => now()->toDateString(),
                    'received_by' => \Modules\TransactionModule\Entities\LedgerTransaction::RECEIVED_BY_COMPANY,
                    'booking_partial_payment_id' => $walletPartial?->id,
                ]);
            }

            if ($digitalPaid > 0) {
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->balance_pending += $digitalPaid;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => null,
                    'booking_id' => $freshBooking['id'],
                    'trx_type' => TRX_TYPE['booking_amount'],
                    'company_flow' => Transaction::FLOW_IN,
                    'debit' => 0,
                    'credit' => $digitalPaid,
                    'balance' => $account->balance_pending,
                    'from_user_id' => $freshBooking->customer_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => null,
                    'to_user_account' => ACCOUNT_STATES[0]['value'],
                    'is_guest' => $freshBooking->is_guest,
                ]);

                ledger_record_in([
                    'amount' => $digitalPaid,
                    'transaction_id' => $digitalTransactionId,
                    'booking_id' => $freshBooking['id'],
                    'payment_method' => $freshBooking->payment_method ?? 'digital_payment',
                    'date' => now()->toDateString(),
                    'received_by' => \Modules\TransactionModule\Entities\LedgerTransaction::RECEIVED_BY_COMPANY,
                    'booking_partial_payment_id' => $digitalPartial?->id,
                ]);
            }

            if ($walletPartial && $walletTransactionId) {
                $walletPartial->update(['transaction_id' => $walletTransactionId]);
            }
            if ($digitalPartial && $digitalTransactionId) {
                $digitalPartial->update(['transaction_id' => $digitalTransactionId]);
            }
        });
    }
}

if (!function_exists('placeBookingTransactionForAdminAdvance')) {
    function placeBookingTransactionForAdminAdvance($booking, float $paidAmount): void
    {
        $paidAmount = round(max(0.0, $paidAmount), 2);
        if ($paidAmount <= 0) {
            return;
        }

        $freshBooking = Booking::query()->find($booking['id'] ?? $booking->id);
        if (! $freshBooking) {
            return;
        }

        $adminUserId = User::where('user_type', ADMIN_USER_TYPES[0])->first()?->id;
        if (! $adminUserId) {
            return;
        }

        DB::transaction(function () use ($freshBooking, $adminUserId, $paidAmount) {
            $account = Account::where('user_id', $adminUserId)->lockForUpdate()->first();
            if (! $account) {
                return;
            }

            $account->balance_pending += $paidAmount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $freshBooking->id,
                'trx_type' => TRX_TYPE['booking_amount'],
                'company_flow' => Transaction::FLOW_IN,
                'debit' => 0,
                'credit' => $paidAmount,
                'balance' => $account->balance_pending,
                'from_user_id' => $freshBooking->customer_id,
                'to_user_id' => $adminUserId,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value'],
                'is_guest' => $freshBooking->is_guest,
            ]);
        });
    }
}

if (!function_exists('placeBookingTransactionForWalletPayment')) {
    function placeBookingTransactionForWalletPayment($booking): void
    {
        $freshBooking = Booking::query()->with('booking_partial_payments')->find($booking['id'] ?? $booking->id);
        if (! $freshBooking) {
            return;
        }

        $receivedAmount = booking_digital_payment_ledger_amount($freshBooking);
        if ($receivedAmount <= 0) {
            return;
        }
        if (wallet_spend_exceeds_per_transaction_limit($receivedAmount)) {
            throw new \RuntimeException('wallet_max_spend_per_transaction');
        }

        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        DB::transaction(function () use ($freshBooking, $admin_user_id, $receivedAmount) {
            $partial = ensure_booking_company_payment_partial_for_ledger(
                $freshBooking,
                $receivedAmount,
                null
            );

            //Admin account update
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending += $receivedAmount;
            $account->save();

            //Admin transaction
            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $freshBooking['id'],
                'trx_type' => TRX_TYPE['booking_amount'],
                'company_flow' => Transaction::FLOW_IN,
                'debit' => 0,
                'credit' => $receivedAmount,
                'balance' => $account->balance_pending,
                'from_user_id' => $freshBooking->customer_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value']
            ]);



            //Customer wallet update
            $user = lock_customer_user_for_wallet((string) $freshBooking['customer_id']);
            $user = debit_customer_wallet_or_fail($user, $receivedAmount, (string) $freshBooking['id']);

            //customer transaction (wallet)
            $walletTransaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $freshBooking['id'],
                'trx_type' => WALLET_TRX_TYPE['wallet_payment'],
                'company_flow' => Transaction::FLOW_NONE,
                'debit' => $receivedAmount,
                'credit' => 0,
                'balance' => $user->wallet_balance,
                'from_user_id' => $freshBooking->customer_id,
                'to_user_id' => $freshBooking->customer_id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => wallet_transaction_booking_reference_note($freshBooking),
            ]);

            $walletTransactionId = (string) $walletTransaction->id;
            if ($partial) {
                $partial->update(['transaction_id' => $walletTransactionId]);
            }

            ledger_record_in([
                'amount' => $receivedAmount,
                'transaction_id' => $walletTransactionId,
                'booking_id' => $freshBooking['id'],
                'payment_method' => 'wallet_payment',
                'date' => now()->toDateString(),
                'received_by' => \Modules\TransactionModule\Entities\LedgerTransaction::RECEIVED_BY_COMPANY,
                'booking_partial_payment_id' => $partial?->id,
            ]);
        });
    }
}


//============ Booking Edit ============
if (!function_exists('removeBookingServiceTransactionForDigitalPayment')) {
    /**
     * Admin -$amount [balance_pending]
     * Customer +$amount [wallet_balance]
     * @param $booking
     * @param $removed_total
     * @return void
     */
    function removeBookingServiceTransactionForDigitalPayment($booking, $removed_total): void
    {
        $amount = 0;

        //refund amount calculation
        if (($booking->booking_partial_payments->isEmpty() && $booking['payment_method'] != 'cash_after_service') || $booking->booking_partial_payments->isNotEmpty()) {

            if ($booking->booking_partial_payments->isEmpty()) { //not partial
                $amount = $removed_total;

            } elseif ($booking->booking_partial_payments->isNotEmpty()) { //partial
                //(wallet + digital/offline) or (wallet + CAS)
                $paid_amount = $booking->booking_partial_payments->sum('paid_amount');

                if (($removed_total-$paid_amount) < 0) { //paid more than booking amount
                    $amount = abs($removed_total-$paid_amount);
                }
            }
        }

        if ($amount > 0) {
            $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
            $primary_transaction = Transaction::where('booking_id', $booking['id'])->whereNull('ref_trx_id')->first()?->id;

            DB::transaction(function () use ($booking, $admin_user_id, $amount, $primary_transaction) {
                //Admin transaction
                $account = Account::where('user_id', $admin_user_id)->first();
                if ($account->balance_pending >= $amount) {
                    $account->balance_pending -= $amount;
                }
                $account->save();

                $primary_transaction = Transaction::create([
                    'ref_trx_id' => $primary_transaction ?? null,
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['booking_amount'],
                    'debit' => $amount,
                    'credit' => 0,
                    'balance' => $account->balance_pending,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => null,
                    'to_user_account' => ACCOUNT_STATES[0]['value']
                ]);

                //customer transaction
                $user = lock_customer_user_for_wallet((string) $booking['customer_id']);
                $user = credit_customer_wallet($user, $amount);

                Transaction::create([
                    'ref_trx_id' => $primary_transaction->id,
                    'booking_id' => $booking['id'],
                    'trx_type' => WALLET_TRX_TYPE['booking_refund'],
                    'debit' => 0,
                    'credit' => $amount,
                    'balance' => $user->wallet_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $booking['customer_id'],
                    'from_user_account' => 'wallet_balance',
                    'to_user_account' => null
                ]);
            });
        }
    }
}


//============ After Complete Booking ============
if (!function_exists('completeBookingTransactionForDigitalPayment')) {
    function completeBookingTransactionForDigitalPayment($booking): void
    {
        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'];
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        $pendingRelease = (float) $booking['total_booking_amount'];
        $cappedPaidDigital = booking_special_settlement_customer_paid_into_admin_pending($booking);
        if ($cappedPaidDigital !== null) {
            $pendingRelease = min($pendingRelease, $cappedPaidDigital);
        }

        $extraFeeForDigital = (float) ($booking['extra_fee'] ?? 0);
        $mainDig = $booking instanceof \Modules\BookingModule\Entities\BookingRepeat
            ? ($booking->relationLoaded('booking') ? $booking->booking : $booking->booking()->first())
            : $booking;
        if ($mainDig && booking_has_special_financial_settlement($booking)
            && \Modules\BookingModule\Services\BookingFinancialSettlementService::outcomeUsesDecidedVisitCharges(trim((string) ($mainDig->settlement_outcome ?? '')))) {
            $extraFeeForDigital = 0.0;
        }

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider, $pendingRelease, $extraFeeForDigital) {

            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending -= $pendingRelease;
            $account->save();

            //Admin transaction (-pending)
            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => $pendingRelease,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions (+receivable)
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable += $booking_amount_without_commission;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['receivable_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[3]['value']
            ]);

            if($admin_commission > 0) {
                //Admin transactions for commission (+received)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $admin_commission;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_commission'],
                    'debit' => 0,
                    'credit' => $admin_commission,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //admin extra fee transaction
            if ($extraFeeForDigital > 0) {
                //Admin transactions for extra fee (+received_balance)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $extraFeeForDigital;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_extra_fee'],
                    'debit' => 0,
                    'credit' => $extraFeeForDigital,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //Admin transactions (+payable)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable += $booking_amount_without_commission;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['payable_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->account_payable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null
            ]);

            //expense
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->total_expense += $promotional_cost_by_admin;
            $account->save();

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_expense += $promotional_cost_by_provider;
            $account->save();
        });
    }
}
if (!function_exists('completeBookingRepeatTransactionForDigitalPayment')) {
    function completeBookingRepeatTransactionForDigitalPayment($booking): void
    {
        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'];
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        $pendingReleaseRepeat = (float) $booking['total_booking_amount'];
        $cappedPaidRepeat = booking_special_settlement_customer_paid_into_admin_pending($booking);
        if ($cappedPaidRepeat !== null) {
            $pendingReleaseRepeat = min($pendingReleaseRepeat, $cappedPaidRepeat);
        }

        $extraFeeRepeatDigital = (float) ($booking['extra_fee'] ?? 0);
        $mainRep = $booking->relationLoaded('booking') ? $booking->booking : $booking->booking()->first();
        if ($mainRep && booking_has_special_financial_settlement($booking)
            && \Modules\BookingModule\Services\BookingFinancialSettlementService::outcomeUsesDecidedVisitCharges(trim((string) ($mainRep->settlement_outcome ?? '')))) {
            $extraFeeRepeatDigital = 0.0;
        }

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider, $pendingReleaseRepeat, $extraFeeRepeatDigital) {

            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending -= $pendingReleaseRepeat;
            $account->save();

            //Admin transaction (-pending)
            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => $pendingReleaseRepeat,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions (+receivable)
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable += $booking_amount_without_commission;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['receivable_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[3]['value']
            ]);

            if($admin_commission > 0) {
                //Admin transactions for commission (+received)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $admin_commission;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_commission'],
                    'debit' => 0,
                    'credit' => $admin_commission,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //admin extra fee transaction
            if ($extraFeeRepeatDigital > 0) {
                //Admin transactions for extra fee (+received_balance)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $extraFeeRepeatDigital;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_extra_fee'],
                    'debit' => 0,
                    'credit' => $extraFeeRepeatDigital,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //Admin transactions (+payable)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable += $booking_amount_without_commission;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['payable_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->account_payable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null
            ]);

            //expense
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->total_expense += $promotional_cost_by_admin;
            $account->save();

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_expense += $promotional_cost_by_provider;
            $account->save();
        });
    }
}

if (!function_exists('completeBookingTransactionForCashAfterService')) {
    function completeBookingTransactionForCashAfterService($booking): void
    {
        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'];
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        $advance = get_booking_advance_paid_amount($booking);
        $commission_net = max(0, $admin_commission - min($advance, $admin_commission));
        $advance_remaining = max(0, $advance - $admin_commission);
        $extra_fee = (float) ($booking['extra_fee'] ?? 0);
        $extra_fee_net = max(0, $extra_fee - $advance_remaining);

        $specialOwes = booking_special_financial_settlement_provider_owes_company($booking);
        if ($specialOwes !== null) {
            $commission_net = $specialOwes;
            $main = $booking instanceof \Modules\BookingModule\Entities\BookingRepeat ? $booking->booking : $booking;
            if ($main && \Modules\BookingModule\Services\BookingFinancialSettlementService::outcomeUsesDecidedVisitCharges(
                trim((string) ($main->settlement_outcome ?? ''))
            )) {
                $extra_fee_net = 0.0;
            }
        }

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider, $commission_net, $extra_fee_net) {

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->received_balance += $booking_amount_without_commission;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->received_balance,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            if ($commission_net > 0) {
                //Provider transactions (for commission; reduced by advance already received by company)
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $commission_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_commission'],
                    'debit' => 0,
                    'credit' => $commission_net,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);
            }

            if ($extra_fee_net > 0) {
                //Provider transactions (for extra fee; reduced by any remaining advance)
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $extra_fee_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_extra_fee'],
                    'debit' => 0,
                    'credit' => $extra_fee_net,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);
            }

            if ($commission_net > 0) {
                //Admin transactions (for commission)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $commission_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['receivable_commission'],
                    'debit' => 0,
                    'credit' => $commission_net,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            if ($extra_fee_net > 0) {
                //Admin transactions (for extra fee)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $extra_fee_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_extra_fee'],
                    'debit' => 0,
                    'credit' => $extra_fee_net,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            //expense (admin)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->total_expense += $promotional_cost_by_admin;
            $account->save();

            //expense (provider)
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_expense += $promotional_cost_by_provider;
            $account->save();
        });
    }
}
if (!function_exists('completeBookingRepeatTransactionForCashAfterService')) {
    function completeBookingRepeatTransactionForCashAfterService($booking): void
    {
        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'];
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        $admin_commission_ledger = $admin_commission;
        $capRepeatCas = booking_repeat_special_settlement_admin_commission_cap_for_cas($booking);
        if ($capRepeatCas !== null) {
            $admin_commission_ledger = $capRepeatCas;
        }

        $extra_fee_repeat_cas = (float) ($booking['extra_fee'] ?? 0);
        $mainRepeatCas = $booking->relationLoaded('booking') ? $booking->booking : $booking->booking()->first();
        if ($mainRepeatCas && booking_has_special_financial_settlement($booking)
            && \Modules\BookingModule\Services\BookingFinancialSettlementService::outcomeUsesDecidedVisitCharges(trim((string) ($mainRepeatCas->settlement_outcome ?? '')))) {
            $extra_fee_repeat_cas = 0.0;
        }

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission_ledger, $extra_fee_repeat_cas, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider) {

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->received_balance += $booking_amount_without_commission;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->received_balance,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            if ($admin_commission_ledger > 0) {
                //Provider transactions (for commission)
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $admin_commission_ledger;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_commission'],
                    'debit' => 0,
                    'credit' => $admin_commission_ledger,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);
            }

            if ($extra_fee_repeat_cas > 0) {
                //Provider transactions (for commission)
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $extra_fee_repeat_cas;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_extra_fee'],
                    'debit' => 0,
                    'credit' => $extra_fee_repeat_cas,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);

            }

            if ($admin_commission_ledger > 0) {
                //Admin transactions (for commission)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $admin_commission_ledger;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['receivable_commission'],
                    'debit' => 0,
                    'credit' => $admin_commission_ledger,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            if ($extra_fee_repeat_cas > 0) {
                //Admin transactions (for commission)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $extra_fee_repeat_cas;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_extra_fee'],
                    'debit' => 0,
                    'credit' => $extra_fee_repeat_cas,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            //expense (admin)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->total_expense += $promotional_cost_by_admin;
            $account->save();

            //expense (provider)
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_expense += $promotional_cost_by_provider;
            $account->save();
        });
    }
}

if (!function_exists('completeBookingTransactionForPartialCas')) {
    /**
     * //digital
     * Admin (-pending) [customer paid]
     * Admin (+received) [commission]
     * Admin (+payable) [provider earning]
     * Provider (+account_receivable) [provider earning]
     * // CAS
     * Provider (+received_balance) [provider earning]
     * Provider (+account_payable) [commission]
     * Provider (+account_receivable) [commission]
     *
     * @param $booking
     * @return void
     */
    function completeBookingTransactionForPartialCas($booking): void
    {
        $booking_partial_payment = BookingPartialPayment::where('booking_id', $booking->id)->where('paid_with', 'wallet')->first();

        if ($booking_partial_payment) {
            $paid_amount = $booking_partial_payment->paid_amount;
            $due_amount = $booking['total_booking_amount'] - $paid_amount;
        } else {
            // No wallet partial (e.g. only offline partial or full CAS) – treat as full amount due at completion
            $paid_amount = 0;
            $due_amount = $booking['total_booking_amount'];
        }

        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'] - ($booking['additional_charge'] ?? 0);
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        $advance = get_booking_advance_paid_amount($booking);
        $commission_cas_portion = booking_amount_proportional_share($admin_commission * $due_amount, $booking['total_booking_amount']);
        $commission_cas_net = max(0, $commission_cas_portion - $advance);

        $specialOwesPartialCas = booking_special_financial_settlement_provider_owes_company($booking);
        if ($specialOwesPartialCas !== null) {
            $commission_cas_net = $specialOwesPartialCas;
        }

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider, $paid_amount, $due_amount, $commission_cas_net) {

            /** digital */
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending -= $paid_amount;
            $account->save();

            //Admin (-pending) [customer paid]
            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => $paid_amount,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null
            ]);

            if($admin_commission > 0) {
                //Admin (+received) [commission]
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += booking_amount_proportional_share($admin_commission * $paid_amount, $booking['total_booking_amount']);
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_commission'],
                    'debit' => 0,
                    'credit' => booking_amount_proportional_share($admin_commission * $paid_amount, $booking['total_booking_amount']),
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            if($booking['extra_fee'] > 0) {
                //Admin transactions for extra fee (+received_balance)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $booking['extra_fee'];
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_extra_fee'],
                    'debit' => 0,
                    'credit' => $booking['extra_fee'],
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //Admin (+payable) [provider earning]
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable += booking_amount_proportional_share($booking_amount_without_commission * $paid_amount, $booking['total_booking_amount']);
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['payable_amount'],
                'debit' => 0,
                'credit' => booking_amount_proportional_share($booking_amount_without_commission * $paid_amount, $booking['total_booking_amount']),
                'balance' => $account->account_payable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null
            ]);

            //Provider (+account_receivable) [provider earning]
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable += booking_amount_proportional_share($booking_amount_without_commission * $paid_amount, $booking['total_booking_amount']);
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['receivable_amount'],
                'debit' => 0,
                'credit' => booking_amount_proportional_share($booking_amount_without_commission * $paid_amount, $booking['total_booking_amount']),
                'balance' => $account->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[3]['value']
            ]);

            /** CAS */
            //Provider (+received_balance) [provider earning]
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->received_balance += booking_amount_proportional_share($booking_amount_without_commission * $due_amount, $booking['total_booking_amount']);
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => booking_amount_proportional_share($booking_amount_without_commission * $due_amount, $booking['total_booking_amount']),
                'balance' => $account->received_balance,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            if ($commission_cas_net > 0) {
                //Provider (+account_payable) [commission; reduced by advance already received by company]
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $commission_cas_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_commission'],
                    'debit' => 0,
                    'credit' => $commission_cas_net,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);
            }

            if ($commission_cas_net > 0) {
                //Admin (+account_receivable) [commission]
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $commission_cas_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['receivable_commission'],
                    'debit' => 0,
                    'credit' => $commission_cas_net,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            //expense
            Account::where('user_id', $admin_user_id)->first()?->increment('total_expense', $promotional_cost_by_admin);
            Account::where('user_id', $provider_user_id)->first()?->increment('total_expense', $promotional_cost_by_provider);
        });
    }
} //partially paid

if (!function_exists('completeBookingTransactionForPartialDigital')) {
    /**
     * @param $booking
     * @return void
     */
    function completeBookingTransactionForPartialDigital($booking): void
    {
        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'] - ($booking['additional_charge'] ?? 0);
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        $advance = get_booking_advance_paid_amount($booking);
        $commission_net = max(0, $admin_commission - $advance);

        $specialOwesPartialDigital = booking_special_financial_settlement_provider_owes_company($booking);
        if ($specialOwesPartialDigital !== null) {
            $commission_net = $specialOwesPartialDigital;
        }

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider, $commission_net) {

            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending -= ($booking['total_booking_amount'] - $booking['additional_charge']);
            $account->save();

            //Admin transaction (-pending)
            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => ($booking['total_booking_amount'] - $booking['additional_charge']),
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions (+receivable)
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable += $booking_amount_without_commission;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['receivable_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[3]['value']
            ]);

            if($admin_commission > 0) {
                //Admin transactions for commission (+received)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $admin_commission;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_commission'],
                    'debit' => 0,
                    'credit' => $admin_commission,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //Admin transactions (+payable)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable += $booking_amount_without_commission;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['payable_amount'],
                'debit' => 0,
                'credit' => $booking_amount_without_commission,
                'balance' => $account->account_payable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null
            ]);

            // Provider commission debt (net of advance) and admin receivable – so Net Payable shows correct collectible amount
            if ($commission_net > 0) {
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $commission_net;
                $account->save();
                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_commission'],
                    'debit' => 0,
                    'credit' => $commission_net,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $commission_net;
                $account->save();
                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['receivable_commission'],
                    'debit' => 0,
                    'credit' => $commission_net,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            //expense
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->total_expense += $promotional_cost_by_admin;
            $account->save();

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_expense += $promotional_cost_by_provider;
            $account->save();
        });
    }
} //partially paid

if (!function_exists('completeBookingTransactionForDigitalPaymentAndExtraService')) {
    function completeBookingTransactionForDigitalPaymentAndExtraService($booking): void
    {
        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'];
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        //----------------------------

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider) {

            //=============== DIGITAL ===============
            $digitally_paid_booking_amount = $booking['total_booking_amount'] - $booking['additional_charge'];
            $cappedPaidExtraMix = booking_special_settlement_customer_paid_into_admin_pending($booking);
            if ($cappedPaidExtraMix !== null) {
                $digitally_paid_booking_amount = min((float) $digitally_paid_booking_amount, $cappedPaidExtraMix);
            }
            $commission_for_digital = round(booking_amount_proportional_share($admin_commission * $digitally_paid_booking_amount, $booking['total_booking_amount']), 2);
            $provider_earning_for_digital = booking_amount_proportional_share($booking_amount_without_commission * $digitally_paid_booking_amount, $booking['total_booking_amount']);

            $extraFeeDigExtraMix = (float) ($booking['extra_fee'] ?? 0);
            $mainMix = $booking instanceof \Modules\BookingModule\Entities\BookingRepeat
                ? ($booking->relationLoaded('booking') ? $booking->booking : $booking->booking()->first())
                : $booking;
            if ($mainMix && booking_has_special_financial_settlement($booking)
                && \Modules\BookingModule\Services\BookingFinancialSettlementService::outcomeUsesDecidedVisitCharges(trim((string) ($mainMix->settlement_outcome ?? '')))) {
                $extraFeeDigExtraMix = 0.0;
            }

            //Admin transaction (-pending)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending -= $digitally_paid_booking_amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => $digitally_paid_booking_amount,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions (+receivable)
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable += $provider_earning_for_digital;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['receivable_amount'],
                'debit' => 0,
                'credit' => $provider_earning_for_digital,
                'balance' => $account->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[3]['value']
            ]);

            if($admin_commission > 0) {
                //Admin transactions for commission (+received)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $commission_for_digital;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_commission'],
                    'debit' => 0,
                    'credit' => $commission_for_digital,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //admin extra fee transaction
            if ($extraFeeDigExtraMix > 0) {
                //Admin transactions for extra fee (+received)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $extraFeeDigExtraMix;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_extra_fee'],
                    'debit' => 0,
                    'credit' => $extraFeeDigExtraMix,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //Admin transactions (+payable)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable += $provider_earning_for_digital;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['payable_amount'],
                'debit' => 0,
                'credit' => $provider_earning_for_digital,
                'balance' => $account->account_payable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null
            ]);

            //=============== CAS ===============
            $due_amount = 0;
            if ($booking?->booking_details_amounts->count() == 1) {
                $due_amount = $booking?->booking_details_amounts->where('paid_with', 'wallet')->first()?->due_amount ?? 0;
            }
            $due_booking_amount = $booking['additional_charge'] + $booking['removed_booking_amount'] + $due_amount;
            $commission_for_cas = round(booking_amount_proportional_share($admin_commission * $due_booking_amount, $booking['total_booking_amount']), 2);
            $advance = get_booking_advance_paid_amount($booking);
            $commission_for_cas_net = max(0, $commission_for_cas - $advance);
            $specialOwesCasMix = booking_special_financial_settlement_provider_owes_company($booking);
            if ($specialOwesCasMix !== null && $due_booking_amount > 0.005 && (float) $digitally_paid_booking_amount < 0.005) {
                $commission_for_cas_net = $specialOwesCasMix;
            }
            $provider_earning_for_cas = booking_amount_proportional_share($booking_amount_without_commission * $due_booking_amount, $booking['total_booking_amount']);

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->received_balance += $provider_earning_for_cas;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => $provider_earning_for_cas,
                'balance' => $account->received_balance,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            if ($commission_for_cas_net > 0) {
                //Provider transactions (for commission; reduced by advance already received by company)
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $commission_for_cas_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_commission'],
                    'debit' => 0,
                    'credit' => $commission_for_cas_net,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);
            }

            if ($commission_for_cas_net > 0) {
                //Admin transactions (for commission)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $commission_for_cas_net;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['receivable_commission'],
                    'debit' => 0,
                    'credit' => $commission_for_cas_net,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            //expense
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->total_expense += $promotional_cost_by_admin;
            $account->save();

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_expense += $promotional_cost_by_provider;
            $account->save();
        });
    }
} //edited booking
if (!function_exists('completeBookingRepeatTransactionForDigitalPaymentAndExtraService')) {
    function completeBookingRepeatTransactionForDigitalPaymentAndExtraService($booking): void
    {
        $breakdown = get_commission_breakdown_for_booking($booking);
        $admin_commission = $breakdown['commission_without_cost'];
        $booking_amount_without_commission = $breakdown['booking_amount_without_commission'];
        $promotional_cost_by_admin = $breakdown['promotional_cost_by_admin'];
        $promotional_cost_by_provider = $breakdown['promotional_cost_by_provider'];

        //user ids (from/to)
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);

        //----------------------------

        DB::transaction(function () use ($booking, $admin_user_id, $provider_user_id, $admin_commission, $booking_amount_without_commission, $promotional_cost_by_admin, $promotional_cost_by_provider) {

            //=============== DIGITAL ===============
            $digitally_paid_booking_amount = $booking['total_booking_amount'] - $booking['additional_charge'];
            $commission_for_digital = round(booking_amount_proportional_share($admin_commission * $digitally_paid_booking_amount, $booking['total_booking_amount']), 2);
            $provider_earning_for_digital = booking_amount_proportional_share($booking_amount_without_commission * $digitally_paid_booking_amount, $booking['total_booking_amount']);


            //Admin transaction (-pending)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->balance_pending -= $digitally_paid_booking_amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => $digitally_paid_booking_amount,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions (+receivable)
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable += $provider_earning_for_digital;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['receivable_amount'],
                'debit' => 0,
                'credit' => $provider_earning_for_digital,
                'balance' => $account->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[3]['value']
            ]);

            if($admin_commission > 0) {
                //Admin transactions for commission (+received)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $commission_for_digital;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_commission'],
                    'debit' => 0,
                    'credit' => $commission_for_digital,
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //admin extra fee transaction
            if($booking['extra_fee'] > 0) {
                //Admin transactions for extra fee (+received)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->received_balance += $booking['extra_fee'];
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['received_extra_fee'],
                    'debit' => 0,
                    'credit' => $booking['extra_fee'],
                    'balance' => $account->received_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[1]['value'],
                    'to_user_account' => null
                ]);
            }

            //Admin transactions (+payable)
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable += $provider_earning_for_digital;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['payable_amount'],
                'debit' => 0,
                'credit' => $provider_earning_for_digital,
                'balance' => $account->account_payable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null
            ]);

            //=============== CAS ===============
            $due_amount = 0;
            if ($booking?->booking_details_amounts->count() == 1) {
                $due_amount = $booking?->booking_details_amounts->where('paid_with', 'wallet')->first()?->due_amount ?? 0;
            }
            $due_booking_amount = $booking['additional_charge'] + $booking['removed_booking_amount'] + $due_amount;
            $commission_for_cas = round(booking_amount_proportional_share($admin_commission * $due_booking_amount, $booking['total_booking_amount']), 2);
            $provider_earning_for_cas = booking_amount_proportional_share($booking_amount_without_commission * $due_booking_amount, $booking['total_booking_amount']);

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->received_balance += $provider_earning_for_cas;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => 0,
                'booking_repeat_id' => $booking['id'],
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => $provider_earning_for_cas,
                'balance' => $account->received_balance,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            if($admin_commission > 0) {
                //Provider transactions (for commission)
                $account = Account::where('user_id', $provider_user_id)->first();
                $account->account_payable += $commission_for_cas;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['payable_commission'],
                    'debit' => 0,
                    'credit' => $commission_for_cas,
                    'balance' => $account->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null
                ]);
            }

            if($admin_commission > 0) {
                //Admin transactions (for commission)
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->account_receivable += $commission_for_cas;
                $account->save();

                Transaction::create([
                    'ref_trx_id' => $primary_transaction['id'],
                    'booking_id' => 0,
                    'booking_repeat_id' => $booking['id'],
                    'trx_type' => TRX_TYPE['receivable_commission'],
                    'debit' => 0,
                    'credit' => $commission_for_cas,
                    'balance' => $account->account_receivable,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null
                ]);
            }

            //expense
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->total_expense += $promotional_cost_by_admin;
            $account->save();

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_expense += $promotional_cost_by_provider;
            $account->save();
        });
    }
} //edited booking repeat


//*** Sync settlement-derived commission to provider account_payable (idempotent) ***
if (!function_exists('record_booking_completion_provider_commission_payable')) {
    /**
     * Post any missing provider commission payable from booking settlement receipts.
     * Covers paths where settlement shows provider_owes_company but legacy completion skipped payable posting.
     */
    function record_booking_completion_provider_commission_payable($booking): void
    {
        if (! $booking || ! ($booking->provider_id ?? null)) {
            return;
        }

        $settled = get_booking_received_and_settlement($booking);
        $target = max(0.0, round((float) ($settled['provider_owes_company'] ?? 0), 2));
        if ($target < 0.01) {
            return;
        }

        $bookingId = (string) $booking->id;
        $already = (float) Transaction::query()
            ->where('booking_id', $bookingId)
            ->whereIn('trx_type', [TRX_TYPE['payable_commission'], TRX_TYPE['payable_extra_fee']])
            ->sum('credit');
        $delta = round($target - $already, 2);
        if ($delta < 0.01) {
            return;
        }

        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()?->id;
        $provider_user_id = get_user_id($booking['provider_id'], PROVIDER_USER_TYPES[0]);
        if (! $admin_user_id || ! $provider_user_id) {
            return;
        }

        DB::transaction(function () use ($bookingId, $delta, $admin_user_id, $provider_user_id) {
            $providerAccount = Account::where('user_id', $provider_user_id)->lockForUpdate()->first();
            $adminAccount = Account::where('user_id', $admin_user_id)->lockForUpdate()->first();
            if (! $providerAccount || ! $adminAccount) {
                return;
            }

            $providerAccount->account_payable += $delta;
            $providerAccount->save();

            $primary = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $bookingId,
                'trx_type' => TRX_TYPE['payable_commission'],
                'debit' => 0,
                'credit' => $delta,
                'balance' => $providerAccount->account_payable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null,
            ]);

            $adminAccount->account_receivable += $delta;
            $adminAccount->save();

            Transaction::create([
                'ref_trx_id' => $primary->id,
                'booking_id' => $bookingId,
                'trx_type' => TRX_TYPE['receivable_commission'],
                'debit' => 0,
                'credit' => $delta,
                'balance' => $adminAccount->account_receivable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[3]['value'],
                'to_user_account' => null,
            ]);
        });
    }
}


//*** (admin) collect cash from provider ***
if (!function_exists('collectCashTransaction')) {
    function collectCashTransaction($provider_id, $collect_amount, ?string $transaction_id = null, ?string $reference_note = null, ?string $ledger_payment_method = null, bool $recordLedger = true, ?string $created_by = null): void
    {
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_user_id = get_user_id($provider_id, PROVIDER_USER_TYPES[0]);
        $created_by = $created_by ?? auth()->id();

        DB::transaction(function () use ($provider_id, $collect_amount, $admin_user_id, $provider_user_id, $transaction_id, $reference_note, $ledger_payment_method, $recordLedger, $created_by) {

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_payable -= $collect_amount;
            $account->save();

            //Provider transactions
            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['paid_commission'],
                'debit' => $collect_amount,
                'credit' => 0,
                'balance' => $account->account_payable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[2]['value'],
                'to_user_account' => null
            ]);

            //Admin transactions
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->received_balance += $collect_amount;
            $account->save();

            $adminReceivedTxn = Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['received_commission'],
                'company_flow' => Transaction::FLOW_IN,
                'debit' => 0,
                'credit' => $collect_amount,
                'balance' => $account->received_balance,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            //admin transactions
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_receivable -= $collect_amount;
            $account->save();

            $adminReceivableTxn = Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['receivable_commission'],
                'debit' => $collect_amount,
                'credit' => 0,
                'balance' => $account->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[3]['value'],
                'to_user_account' => null
            ]);

            if ($recordLedger) {
                $ledger = ledger_record_in([
                    'amount' => $collect_amount,
                    'transaction_id' => $transaction_id,
                    'booking_id' => null,
                    'provider_id' => $provider_id,
                    'payment_method' => $ledger_payment_method ?: 'collect_from_provider',
                    'date' => now()->toDateString(),
                    'received_by' => \Modules\TransactionModule\Entities\LedgerTransaction::RECEIVED_BY_COMPANY,
                    'reference_note' => $reference_note,
                    'created_by' => $created_by,
                ]);
                $settlementRef = provider_settlement_ledger_trx_reference((string) $ledger->id);
                Transaction::query()
                    ->whereIn('id', [$primary_transaction->id, $adminReceivedTxn->id, $adminReceivableTxn->id])
                    ->update(['reference_note' => $settlementRef]);
            }
        });
    }
}


//*** (provider) withdraw from admin ***
if (!function_exists('withdrawRequestTransaction')) {
    function withdrawRequestTransaction($provider_user_id, $withdrawal_amount) {

        DB::transaction(function () use ($withdrawal_amount, $provider_user_id) {

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable -= $withdrawal_amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['withdrawable_amount'],
                'debit' => $withdrawal_amount,
                'credit' => 0,
                'balance' => $account->account_receivable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[3]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->balance_pending += $withdrawal_amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => 0,
                'credit' => $withdrawal_amount,
                'balance' => $account->balance_pending,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value']
            ]);
        });
    }
}

if (!function_exists('withdrawRequestAcceptTransaction')) {
    function withdrawRequestAcceptTransaction($provider_user_id, $withdrawal_amount, ?string $transaction_id = null, ?string $withdraw_request_id = null) {
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $provider_id = Provider::where('user_id', $provider_user_id)->value('id');

        DB::transaction(function () use ($admin_user_id, $withdrawal_amount, $provider_user_id, $provider_id, $transaction_id, $withdraw_request_id) {
            $ledgerTxn = $transaction_id !== null && trim($transaction_id) !== ''
                ? \Modules\BookingModule\Services\AdminCompanyInflowPaymentService::truncateLedgerTransactionIdField($transaction_id)
                : null;

            $referenceNote = 'Provider withdrawal';
            if ($withdraw_request_id) {
                $referenceNote .= ' request '.$withdraw_request_id;
            }

            ledger_record_out([
                'amount' => $withdrawal_amount,
                'transaction_id' => $ledgerTxn !== '' ? $ledgerTxn : null,
                'reason' => \Modules\TransactionModule\Entities\LedgerTransaction::REASON_PROVIDER_PAYOUT,
                'date' => now()->toDateString(),
                'reference_note' => $referenceNote,
                'provider_id' => $provider_id,
            ]);

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->balance_pending -= $withdrawal_amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => $withdrawal_amount,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_withdrawn += $withdrawal_amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => $withdrawal_amount,
                'balance' => $account->total_withdrawn,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[4]['value'],
                'to_user_account' => null
            ]);

            //Admin transactions
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable -= $withdrawal_amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['paid_amount'],
                'debit' => $withdrawal_amount,
                'credit' => 0,
                'balance' => $account->account_payable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[2]['value']
            ]);
        });
    }
}

if (!function_exists('withdraw_request_payout_ledger_query')) {
    function withdraw_request_payout_ledger_query(\Modules\ProviderManagement\Entities\WithdrawRequest $withdrawRequest)
    {
        $providerId = Provider::where('user_id', $withdrawRequest->user_id)->value('id');

        return \Modules\TransactionModule\Entities\LedgerTransaction::query()
            ->where('provider_id', $providerId)
            ->where('type', \Modules\TransactionModule\Entities\LedgerTransaction::TYPE_OUT)
            ->where('reason', \Modules\TransactionModule\Entities\LedgerTransaction::REASON_PROVIDER_PAYOUT)
            ->where('amount', $withdrawRequest->amount)
            ->where('created_at', '>=', $withdrawRequest->created_at)
            ->orderByDesc('created_at');
    }
}

if (!function_exists('withdraw_request_payout_already_recorded')) {
    function withdraw_request_payout_already_recorded(\Modules\ProviderManagement\Entities\WithdrawRequest $withdrawRequest): bool
    {
        return withdraw_request_payout_ledger_query($withdrawRequest)->exists();
    }
}

if (!function_exists('settleWithdrawRequestPayout')) {
    /**
     * Record provider payout on settle (or attach transaction id to legacy approve-time ledger rows).
     */
    function settleWithdrawRequestPayout(\Modules\ProviderManagement\Entities\WithdrawRequest $withdrawRequest, string $transactionId): void
    {
        $ledgerTxn = \Modules\BookingModule\Services\AdminCompanyInflowPaymentService::truncateLedgerTransactionIdField($transactionId);
        $referenceNote = 'Provider withdrawal request '.$withdrawRequest->id;

        $ledger = withdraw_request_payout_ledger_query($withdrawRequest)
            ->where(function ($query) {
                $query->whereNull('transaction_id')->orWhere('transaction_id', '');
            })
            ->first();

        if ($ledger) {
            $ledger->transaction_id = $ledgerTxn !== '' ? $ledgerTxn : null;
            $ledger->reference_note = $referenceNote;
            $ledger->save();

            return;
        }

        if (! withdraw_request_payout_already_recorded($withdrawRequest)) {
            withdrawRequestAcceptTransaction(
                $withdrawRequest->user_id,
                $withdrawRequest->amount,
                $transactionId,
                $withdrawRequest->id
            );
        }

        if (function_exists('send_provider_withdraw_settled_notification')) {
            $withdrawRequest->refresh();
            send_provider_withdraw_settled_notification($withdrawRequest);
        }
    }
}

if (!function_exists('withdrawRequestAcceptForAdjustTransaction')) {
    function withdrawRequestAcceptForAdjustTransaction($provider_user_id, $withdrawal_amount) {
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;

        DB::transaction(function () use ($admin_user_id, $withdrawal_amount, $provider_user_id) {

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable -= $withdrawal_amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['withdrawable_amount'],
                'debit' => $withdrawal_amount,
                'credit' => 0,
                'balance' => $account->account_receivable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[3]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_withdrawn += $withdrawal_amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => $withdrawal_amount,
                'balance' => $account->total_withdrawn,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[4]['value'],
                'to_user_account' => null
            ]);

            //Admin transactions
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->account_payable -= $withdrawal_amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['paid_amount'],
                'debit' => $withdrawal_amount,
                'credit' => 0,
                'balance' => $account->account_payable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[2]['value']
            ]);
        });
    }
}

/**
 * Record a manual payment from company to provider (e.g. bank transfer).
 * Reduces provider's account_receivable and admin's account_payable, creates ledger OUT and transactions.
 */
if (!function_exists('recordPaymentToProvider')) {
    function recordPaymentToProvider(string $provider_user_id, float $amount, ?string $transaction_id = null, ?string $reference_note = null, ?string $provider_id = null, bool $allowBookingBackedReceivableTopUp = false): void
    {
        if ($amount <= 0) {
            return;
        }

        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;

        DB::transaction(function () use ($admin_user_id, $provider_user_id, $amount, $transaction_id, $reference_note, $provider_id, $allowBookingBackedReceivableTopUp) {
            $provider_account = Account::where('user_id', $provider_user_id)->lockForUpdate()->first();
            $admin_account = Account::where('user_id', $admin_user_id)->lockForUpdate()->first();
            if (!$provider_account || !$admin_account) {
                throw new \InvalidArgumentException('Insufficient amount or invalid provider account.');
            }

            $receivableTopUp = 0.0;
            $payableTopUp = 0.0;
            if ($allowBookingBackedReceivableTopUp) {
                $receivableTopUp = max(0.0, $amount - (float) $provider_account->account_receivable);
                if ($receivableTopUp > 0.009) {
                    $provider_account->account_receivable += $receivableTopUp;
                }
                $payableTopUp = max(0.0, $amount - (float) $admin_account->account_payable);
                if ($payableTopUp > 0.009) {
                    $admin_account->account_payable += $payableTopUp;
                }
                if ($receivableTopUp > 0.009 || $payableTopUp > 0.009) {
                    $provider_account->save();
                    $admin_account->save();
                }
            }

            if ((float) $provider_account->account_receivable + 0.0001 < $amount) {
                throw new \InvalidArgumentException('Insufficient amount or invalid provider account.');
            }

            $ledgerTxn = $transaction_id !== null && $transaction_id !== ''
                ? \Modules\BookingModule\Services\AdminCompanyInflowPaymentService::truncateLedgerTransactionIdField($transaction_id)
                : null;
            $note = trim((string) ($reference_note ?? ''));
            $ledger = ledger_record_out([
                'amount' => $amount,
                'transaction_id' => $ledgerTxn !== '' ? $ledgerTxn : null,
                'booking_id' => null,
                'provider_id' => $provider_id,
                'reason' => \Modules\TransactionModule\Entities\LedgerTransaction::REASON_PROVIDER_PAYOUT,
                'date' => now()->toDateString(),
                'reference_note' => $note !== '' ? $note : null,
                'created_by' => auth()->id(),
            ]);
            $trxRef = provider_settlement_ledger_trx_reference((string) $ledger->id, $receivableTopUp, $payableTopUp);

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable -= $amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['withdrawable_amount'],
                'debit' => $amount,
                'credit' => 0,
                'balance' => $account->account_receivable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[3]['value'],
                'to_user_account' => null,
                'reference_note' => $trxRef,
            ]);

            $account = Account::where('user_id', $provider_user_id)->first();
            $account->total_withdrawn += $amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['received_amount'],
                'debit' => 0,
                'credit' => $amount,
                'balance' => $account->total_withdrawn,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[4]['value'],
                'to_user_account' => null,
                'reference_note' => $trxRef,
            ]);

            $admin_account_row = Account::where('user_id', $admin_user_id)->first();
            $admin_account_row->account_payable -= $amount;
            $admin_account_row->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['paid_amount'],
                'company_flow' => Transaction::FLOW_OUT,
                'debit' => $amount,
                'credit' => 0,
                'balance' => $admin_account_row->account_payable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[2]['value'],
                'reference_note' => $trxRef,
            ]);
        });

        $resolvedProviderId = $provider_id;
        if (! $resolvedProviderId) {
            $resolvedProviderId = \Modules\ProviderManagement\Entities\Provider::where('user_id', $provider_user_id)->value('id');
        }

        send_provider_settlement_received_notification($resolvedProviderId, $amount);
    }
}

if (!function_exists('provider_settlement_ledger_trx_reference')) {
    /**
     * Link account transactions back to a provider settlement ledger row.
     * Optional r/p suffixes are the silent receivable/payable top-up applied before an advance payout.
     */
    function provider_settlement_ledger_trx_reference(string $ledgerId, float $receivableTopUp = 0.0, float $payableTopUp = 0.0): string
    {
        $ref = 'psl:'.$ledgerId;
        if ($receivableTopUp > 0.009 || $payableTopUp > 0.009) {
            $ref .= '|r:'.number_format(max(0, $receivableTopUp), 2, '.', '');
            $ref .= '|p:'.number_format(max(0, $payableTopUp), 2, '.', '');
        }

        return $ref;
    }
}

if (!function_exists('provider_settlement_ledger_topups_from_reference')) {
    /**
     * @return array{0: float, 1: float} receivable top-up, admin payable top-up
     */
    function provider_settlement_ledger_topups_from_reference(?string $reference): array
    {
        $receivable = 0.0;
        $payable = 0.0;
        $reference = (string) $reference;
        if (preg_match('/\|r:([0-9]+(?:\.[0-9]+)?)/', $reference, $match)) {
            $receivable = round((float) $match[1], 2);
        }
        if (preg_match('/\|p:([0-9]+(?:\.[0-9]+)?)/', $reference, $match)) {
            $payable = round((float) $match[1], 2);
        }

        return [$receivable, $payable];
    }
}

if (!function_exists('provider_settlement_ledger_is_withdrawal_payout')) {
    function provider_settlement_ledger_is_withdrawal_payout(LedgerTransaction $ledger): bool
    {
        return str_starts_with(ltrim((string) ($ledger->reference_note ?? '')), 'Provider withdrawal');
    }
}

if (!function_exists('provider_settlement_ledger_is_revertible')) {
    /**
     * Manual “add payment to provider” (OUT) and “collect from provider” (IN).
     * Approved withdrawal payouts stay on the withdraw-request flow.
     */
    function provider_settlement_ledger_is_revertible(LedgerTransaction $ledger): bool
    {
        if ($ledger->provider_id === null || $ledger->booking_id !== null) {
            return false;
        }

        if ($ledger->type === LedgerTransaction::TYPE_OUT) {
            return $ledger->reason === LedgerTransaction::REASON_PROVIDER_PAYOUT
                && ! provider_settlement_ledger_is_withdrawal_payout($ledger);
        }

        return $ledger->type === LedgerTransaction::TYPE_IN;
    }
}

if (!function_exists('provider_settlement_legacy_primary_for_ledger')) {
    /**
     * Pair an older settlement ledger row (no psl: reference) with its account transactions.
     */
    function provider_settlement_legacy_primary_for_ledger(LedgerTransaction $ledger, string $providerUserId): ?Transaction
    {
        $amount = round((float) $ledger->amount, 2);
        $isPayout = $ledger->type === LedgerTransaction::TYPE_OUT;

        $ledgers = LedgerTransaction::query()
            ->where('provider_id', $ledger->provider_id)
            ->when($isPayout, function ($query) {
                $query->where('type', LedgerTransaction::TYPE_OUT)
                    ->where('reason', LedgerTransaction::REASON_PROVIDER_PAYOUT)
                    ->whereNull('booking_id');
            }, function ($query) {
                $query->where('type', LedgerTransaction::TYPE_IN)
                    ->whereNull('booking_id');
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(function (LedgerTransaction $row) use ($amount, $isPayout) {
                if (abs(round((float) $row->amount, 2) - $amount) > 0.001) {
                    return false;
                }
                if ($isPayout && provider_settlement_ledger_is_withdrawal_payout($row)) {
                    return false;
                }
                if (! provider_settlement_ledger_is_revertible($row)) {
                    return false;
                }

                return ! Transaction::query()->where('reference_note', 'like', 'psl:'.$row->id.'%')->exists();
            })
            ->values();

        if ($ledgers->isEmpty()) {
            return null;
        }

        $trxType = $isPayout ? TRX_TYPE['withdrawable_amount'] : TRX_TYPE['paid_commission'];
        $fromAccount = $isPayout ? ACCOUNT_STATES[3]['value'] : ACCOUNT_STATES[2]['value'];

        $primaries = Transaction::query()
            ->whereNull('booking_id')
            ->whereNull('ref_trx_id')
            ->where('trx_type', $trxType)
            ->where('from_user_id', $providerUserId)
            ->where('from_user_account', $fromAccount)
            ->whereRaw('ROUND(debit, 2) = ?', [number_format($amount, 2, '.', '')])
            ->where(function ($query) {
                $query->whereNull('reference_note')
                    ->orWhere('reference_note', '')
                    ->orWhere('reference_note', 'not like', 'psl:%');
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(function (Transaction $tx) use ($isPayout) {
                $children = Transaction::query()->where('ref_trx_id', $tx->id)->get();
                if ($isPayout) {
                    $hasWithdrawn = $children->contains(fn ($child) => $child->trx_type === TRX_TYPE['received_amount']
                        && (string) $child->from_user_account === ACCOUNT_STATES[4]['value']);
                    $hasPayable = $children->contains(fn ($child) => $child->trx_type === TRX_TYPE['paid_amount']
                        && (string) $child->to_user_account === ACCOUNT_STATES[2]['value']);

                    return $hasWithdrawn && $hasPayable;
                }

                $hasReceived = $children->contains(fn ($child) => $child->trx_type === TRX_TYPE['received_commission']
                    && (string) $child->to_user_account === ACCOUNT_STATES[1]['value']);
                $hasReceivable = $children->contains(fn ($child) => $child->trx_type === TRX_TYPE['receivable_commission']
                    && (string) $child->from_user_account === ACCOUNT_STATES[3]['value']);

                return $hasReceived && $hasReceivable;
            })
            ->values();

        $pairs = [];
        foreach ($ledgers as $row) {
            foreach ($primaries as $tx) {
                if (! $row->created_at || ! $tx->created_at) {
                    continue;
                }
                $delta = abs($row->created_at->getTimestamp() - $tx->created_at->getTimestamp());
                if ($delta <= 15) {
                    $pairs[] = ['delta' => $delta, 'ledger_id' => (string) $row->id, 'tx' => $tx];
                }
            }
        }
        usort($pairs, function (array $a, array $b) {
            return $a['delta'] <=> $b['delta'] ?: strcmp($a['ledger_id'], $b['ledger_id']);
        });

        $usedLedgers = [];
        $usedTx = [];
        $match = null;
        foreach ($pairs as $pair) {
            if (isset($usedLedgers[$pair['ledger_id']]) || isset($usedTx[$pair['tx']->id])) {
                continue;
            }
            $usedLedgers[$pair['ledger_id']] = true;
            $usedTx[$pair['tx']->id] = true;
            if ($pair['ledger_id'] === (string) $ledger->id) {
                $match = $pair['tx'];
            }
        }

        return $match;
    }
}

if (!function_exists('provider_settlement_transactions_for_ledger')) {
    function provider_settlement_transactions_for_ledger(LedgerTransaction $ledger, string $providerUserId): \Illuminate\Support\Collection
    {
        $linked = Transaction::query()
            ->where('reference_note', 'like', 'psl:'.$ledger->id.'%')
            ->lockForUpdate()
            ->get();
        if ($linked->isNotEmpty()) {
            return $linked->unique('id')->values();
        }

        $primary = provider_settlement_legacy_primary_for_ledger($ledger, $providerUserId);
        if (! $primary) {
            return collect();
        }

        $children = Transaction::query()->where('ref_trx_id', $primary->id)->lockForUpdate()->get();

        return collect([$primary])->merge($children)->unique('id')->values();
    }
}

if (!function_exists('provider_settlement_reverse_account_deltas')) {
    /**
     * Inverse of the account movements encoded on the given transactions.
     *
     * @param  \Illuminate\Support\Collection<int, Transaction>  $transactions
     */
    function provider_settlement_reverse_account_deltas(\Illuminate\Support\Collection $transactions): void
    {
        $accountDeltas = [];
        foreach ($transactions as $tx) {
            if ($tx->to_user_id && $tx->to_user_account && (float) $tx->credit > 0) {
                $accountDeltas[$tx->to_user_id][$tx->to_user_account] = ($accountDeltas[$tx->to_user_id][$tx->to_user_account] ?? 0) - (float) $tx->credit;
            }
            if ($tx->from_user_id && $tx->from_user_account && (float) $tx->credit > 0 && empty($tx->to_user_account)) {
                $accountDeltas[$tx->from_user_id][$tx->from_user_account] = ($accountDeltas[$tx->from_user_id][$tx->from_user_account] ?? 0) - (float) $tx->credit;
            }
            if ($tx->from_user_id && $tx->from_user_account && (float) $tx->debit > 0) {
                $accountDeltas[$tx->from_user_id][$tx->from_user_account] = ($accountDeltas[$tx->from_user_id][$tx->from_user_account] ?? 0) + (float) $tx->debit;
            }
            if ($tx->to_user_id && $tx->to_user_account && (float) $tx->debit > 0 && empty($tx->from_user_account)) {
                $accountDeltas[$tx->to_user_id][$tx->to_user_account] = ($accountDeltas[$tx->to_user_id][$tx->to_user_account] ?? 0) + (float) $tx->debit;
            }
        }

        $allowed = ['balance_pending', 'received_balance', 'account_payable', 'account_receivable', 'total_withdrawn'];
        foreach ($accountDeltas as $userId => $deltas) {
            $account = Account::where('user_id', $userId)->lockForUpdate()->first();
            if (! $account) {
                throw new \RuntimeException('provider_settlement_not_revertible');
            }
            foreach ($deltas as $accountKey => $delta) {
                if (! in_array($accountKey, $allowed, true)) {
                    continue;
                }
                $next = round((float) ($account->$accountKey ?? 0) + (float) $delta, 2);
                if ($next < -0.001) {
                    throw new \RuntimeException(
                        $accountKey === 'total_withdrawn'
                            ? 'provider_settlement_withdrawn_short'
                            : ($accountKey === 'received_balance'
                                ? 'provider_settlement_received_short'
                                : 'provider_settlement_not_revertible')
                    );
                }
                $account->$accountKey = max(0, $next);
            }
            $account->save();
        }
    }
}

if (!function_exists('revertProviderSettlementLedger')) {
    /**
     * Remove one manual provider settlement (payout to provider or collection from provider)
     * and reverse the account balances it moved.
     *
     * @throws \RuntimeException provider_settlement_not_found|provider_settlement_not_revertible|provider_settlement_transactions_missing|provider_settlement_withdrawn_short|provider_settlement_received_short
     */
    function revertProviderSettlementLedger(string $providerId, string $ledgerId): void
    {
        $ledgerId = trim($ledgerId);
        if ($ledgerId === '') {
            throw new \RuntimeException('provider_settlement_not_found');
        }

        $providerUserId = Provider::where('id', $providerId)->value('user_id');
        if (! $providerUserId) {
            throw new \RuntimeException('provider_settlement_not_found');
        }

        Account::$deferCashLimitSuspension = true;
        try {
            DB::transaction(function () use ($providerId, $ledgerId, $providerUserId) {
            $ledger = LedgerTransaction::query()
                ->where('provider_id', $providerId)
                ->whereKey($ledgerId)
                ->lockForUpdate()
                ->first();

            if (! $ledger) {
                throw new \RuntimeException('provider_settlement_already_reverted');
            }
            if (! provider_settlement_ledger_is_revertible($ledger)) {
                throw new \RuntimeException('provider_settlement_not_revertible');
            }

            $transactions = provider_settlement_transactions_for_ledger($ledger, (string) $providerUserId);
            if ($transactions->count() < 3) {
                throw new \RuntimeException('provider_settlement_transactions_missing');
            }

            provider_settlement_reverse_account_deltas($transactions);

            $topUpReference = '';
            foreach ($transactions as $tx) {
                $note = (string) ($tx->reference_note ?? '');
                if (str_contains($note, '|r:') || str_contains($note, '|p:')) {
                    $topUpReference = $note;
                    break;
                }
            }
            [$receivableTopUp, $payableTopUp] = provider_settlement_ledger_topups_from_reference($topUpReference);
            if ($receivableTopUp > 0.009 || $payableTopUp > 0.009) {
                $providerAccount = Account::where('user_id', $providerUserId)->lockForUpdate()->first();
                $adminUserId = User::where('user_type', ADMIN_USER_TYPES[0])->value('id');
                $adminAccount = $adminUserId ? Account::where('user_id', $adminUserId)->lockForUpdate()->first() : null;
                if (! $providerAccount || ! $adminAccount) {
                    throw new \RuntimeException('provider_settlement_not_revertible');
                }
                $providerAccount->account_receivable = round((float) $providerAccount->account_receivable - $receivableTopUp, 2);
                $adminAccount->account_payable = round((float) $adminAccount->account_payable - $payableTopUp, 2);
                if ((float) $providerAccount->account_receivable < -0.001 || (float) $adminAccount->account_payable < -0.001) {
                    throw new \RuntimeException('provider_settlement_not_revertible');
                }
                $providerAccount->account_receivable = max(0, (float) $providerAccount->account_receivable);
                $adminAccount->account_payable = max(0, (float) $adminAccount->account_payable);
                $providerAccount->save();
                $adminAccount->save();
            }

            Transaction::query()->whereIn('id', $transactions->pluck('id'))->delete();
            $ledger->delete();
            });
        } finally {
            Account::$deferCashLimitSuspension = false;
        }

        provider_apply_cash_limit_suspension_for_provider($providerId, sendNotifications: false);
    }
}

if (!function_exists('withdrawRequestDenyTransaction')) {
    function withdrawRequestDenyTransaction($provider_user_id, $withdrawal_amount) {

        DB::transaction(function () use ($withdrawal_amount, $provider_user_id) {

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->account_receivable += $withdrawal_amount;
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['withdrawable_amount'],
                'debit' => 0,
                'credit' => $withdrawal_amount,
                'balance' => $account->account_receivable,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => ACCOUNT_STATES[3]['value'],
                'to_user_account' => null
            ]);

            //Provider transactions
            $account = Account::where('user_id', $provider_user_id)->first();
            $account->balance_pending -= $withdrawal_amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction['id'],
                'booking_id' => null,
                'trx_type' => TRX_TYPE['pending_amount'],
                'debit' => $withdrawal_amount,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $provider_user_id,
                'to_user_id' => $provider_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value']
            ]);
        });
    }
}


//*** FUND ***
if (!function_exists('addFundTransaction')) {
    function addFundTransaction($user_id, $amount, $reference) {

        DB::transaction(function () use ($user_id, $amount, $reference) {

            //Provider transactions
            $user = lock_customer_user_for_wallet((string) $user_id);
            $user = credit_customer_wallet($user, $amount);

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['fund_by_admin'],
                'debit' => 0,
                'credit' => $amount,
                'balance' => $user->wallet_balance,
                'from_user_id' => $user_id,
                'to_user_id' => $user_id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => $reference,
            ]);

        });
    }
}

if (!function_exists('grant_customer_welcome_bonus')) {
    function grant_customer_welcome_bonus(User $user): void
    {
        if ($user->user_type !== 'customer') {
            return;
        }

        $walletEnabled = (int) (business_config('customer_wallet', 'customer_config')->live_values ?? 0);
        $bonusEnabled = (int) (business_config('customer_welcome_bonus', 'customer_config')->live_values ?? 0);
        $amount = (float) (business_config('customer_welcome_bonus_amount', 'customer_config')->live_values ?? 0);

        if (!$walletEnabled || !$bonusEnabled || $amount <= 0) {
            return;
        }

        $alreadyGranted = Transaction::query()
            ->where('to_user_id', $user->id)
            ->where('trx_type', TRX_TYPE['welcome_bonus'])
            ->exists();

        if ($alreadyGranted) {
            return;
        }

        $adminUserId = User::where('user_type', ADMIN_USER_TYPES[0])->value('id');

        DB::transaction(function () use ($user, $amount, $adminUserId) {
            $user = lock_customer_user_for_wallet((string) $user->id);
            $user = credit_customer_wallet($user, $amount);

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['welcome_bonus'],
                'debit' => 0,
                'credit' => $amount,
                'balance' => $user->wallet_balance,
                'from_user_id' => $adminUserId,
                'to_user_id' => $user->id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => 'welcome_bonus',
            ]);

            if ($adminUserId) {
                $account = Account::where('user_id', $adminUserId)->first();
                if ($account) {
                    $account->total_expense += $amount;
                    $account->save();
                }
            }
        });

        $user = User::find($user->id);
        if ($user) {
            send_customer_welcome_bonus_notification($user, $amount);

            if (function_exists('admin_inbox_notify_welcome_bonus')) {
                admin_inbox_notify_welcome_bonus($user, $amount);
            }
        }
    }
}

//*** Referral Earn ***
if (!function_exists('referralEarningTransactionDuringRegistration')) {
    function referralEarningTransactionDuringRegistration($user, $amount) {

        DB::transaction(function () use ($user, $amount) {

            //Customer account
            $account = Account::where('user_id', $user->id)->first();
            $account->balance_pending += $amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['referral_earning'],
                'debit' => 0,
                'credit' => $amount,
                'balance' => $account->balance_pending,
                'from_user_id' => $user->id,
                'to_user_id' => $user->id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value'],
                'reference_note' => $user->ref_code,
            ]);

        });
    }
}

if (!function_exists('referralEarningTransactionAfterBookingComplete')) {
    function referralEarningTransactionAfterBookingComplete($user, $amount) {

        DB::transaction(function () use ($user, $amount) {

            //Customer account (removed from PENDING)
            $account = Account::where('user_id', $user->id)->first();
            $account->balance_pending -= $amount;
            $account->save();

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['referral_earning'],
                'debit' => $amount,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $user->id,
                'to_user_id' => $user->id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[0]['value'],
                'reference_note' => $user->ref_code,
            ]);

            //Customer account (add in RECEIVABLE)
            $user = lock_customer_user_for_wallet((string) $user->id);
            $user = credit_customer_wallet($user, $amount);

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['referral_earning'],
                'debit' => 0,
                'credit' => $amount,
                'balance' => $user->wallet_balance,
                'from_user_id' => $user->id,
                'to_user_id' => $user->id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => $user->ref_code,
            ]);

        });
    }
}

if (!function_exists('referralEarningTransactionAfterBookingCompleteFirst')) {
    function referralEarningTransactionAfterBookingCompleteFirst($user, $amount, $bookingId) {

        DB::transaction(function () use ($user, $amount, $bookingId) {

            $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $bookingId,
                'trx_type' => TRX_TYPE['referral_discount'],
                'debit' => $amount,
                'credit' => 0,
                'balance' => 0,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => null,
                'reference_note' => $user->ref_code,
            ]);

        });
    }
}

if (!function_exists('referralEarningTransactionAfterBookingRepeatCompleteFirst')) {
    function referralEarningTransactionAfterBookingRepeatCompleteFirst($user, $amount, $bookingId) {

        DB::transaction(function () use ($user, $amount, $bookingId) {

            $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => 0,
                'booking_repeat_id' => $bookingId,
                'trx_type' => TRX_TYPE['referral_discount'],
                'debit' => $amount,
                'credit' => 0,
                'balance' => 0,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => null,
                'reference_note' => $user->ref_code,
            ]);

        });
    }
}


//*** Loyalty point ***
if (!function_exists('loyaltyPointWalletTransferTransaction')) {
    function loyaltyPointWalletTransferTransaction($user_id, $point, $amount) {

        DB::transaction(function () use ($user_id, $point, $amount) {

            $user = lock_customer_user_for_wallet((string) $user_id);
            $user = debit_customer_loyalty_points_or_fail($user, (float) $point);
            $user = credit_customer_wallet($user, (float) $amount);

            //transaction
            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['loyalty_point_earning'],
                'debit' => 0,
                'credit' => $amount,
                'balance' => $user->wallet_balance,
                'from_user_id' => $user_id,
                'to_user_id' => $user_id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => null,
            ]);

            //transaction
            LoyaltyPointTransaction::create([
                'user_id' => $user_id,
                'debit' => $point,
                'credit' => 0,
                'balance' => $user->loyalty_point,
                'reference' => null,
                'transaction_type' => null,
            ]);
        });
    }
}

if (!function_exists('loyaltyPointTransaction')) {
    function loyaltyPointTransaction($user_id, $point, ?string $bookingId = null) {

        DB::transaction(function () use ($user_id, $point) {

            //point update
            $user = lock_customer_user_for_wallet((string) $user_id);
            $user->loyalty_point = round((float) $user->loyalty_point + (float) $point, 2);
            $user->save();

            //transaction
            LoyaltyPointTransaction::create([
                'user_id' => $user_id,
                'debit' => 0,
                'credit' => $point,
                'balance' => $user->loyalty_point,
                'reference' => null,
                'transaction_type' => null,
            ]);
        });

        $user = User::find($user_id);
        if ($user) {
            send_customer_loyalty_point_notification($user, (float) $point, 'loyalty_point', $bookingId);
        }
    }
}

//*** Add Fund ***
if (!function_exists('addFundTransactions')) {
    function addFundTransactions($customer_user_id, $amount): void
    {
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $bonus = get_add_money_bonus($amount);

        DB::transaction(function () use ($customer_user_id, $amount, $admin_user_id, $bonus) {

            //customer wallet update
            $user = lock_customer_user_for_wallet((string) $customer_user_id);
            $user = credit_customer_wallet($user, (float) $amount);

            Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['add_fund'],
                'debit' => 0,
                'credit' => $amount,
                'balance' => $user->wallet_balance,
                'from_user_id' => null,
                'to_user_id' => $user->id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => null,
            ]);

            if($bonus > 0) {
                $user = lock_customer_user_for_wallet((string) $customer_user_id);
                $user = credit_customer_wallet($user, (float) $bonus);

                //send notification
                $title =  with_currency_symbol($bonus) . ' ' . get_push_notification_message('add_fund_wallet', 'customer_notification', $user?->current_language_key);
                $description = get_push_notification_description('add_fund_wallet', 'customer_notification', $user?->current_language_key);
                $permission = isNotificationActive($user?->provider?->id, 'wallet', 'notification', 'user');
                $data_info = [
                    'user_name' => $user?->first_name . ' '. $user->last_name
                ];
                if (user_has_fcm_devices($user) && $title && $permission) {
                    device_notification_for_user($user, $title, $description, null, null, NOTIFICATION_TYPE['wallet'], null, $customer_user_id, $data_info);
                }

                Transaction::create([
                    'ref_trx_id' => null,
                    'booking_id' => null,
                    'trx_type' => TRX_TYPE['add_fund_bonus'],
                    'debit' => 0,
                    'credit' => $bonus,
                    'balance' => $user->wallet_balance,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $user->id,
                    'from_user_account' => null,
                    'to_user_account' => 'user_wallet',
                    'reference_note' => null,
                ]);

                //expense
                $account = Account::where('user_id', $admin_user_id)->first();
                $account->total_expense += $bonus;
                $account->save();
            }
        });
    }
}


//*** Refund ***
if (!function_exists('processBookingWalletRefund')) {
    /**
     * Credit customer wallet and record ledger OUT for an admin-initiated wallet refund on a canceled booking.
     */
    function processBookingWalletRefund($booking, float $refundAmount, ?string $referenceNote = null): void
    {
        $refundAmount = round(max(0.0, $refundAmount), 2);
        if ($refundAmount < 0.01) {
            return;
        }

        $referenceNote = trim((string) ($referenceNote ?? ''));
        if ($referenceNote === '') {
            $referenceNote = 'wallet_refund';
        }

        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        DB::transaction(function () use ($booking, $admin_user_id, $refundAmount, $referenceNote) {
            $ledger = ledger_record_out([
                'amount' => $refundAmount,
                'booking_id' => $booking['id'],
                'reason' => LedgerTransaction::REASON_REFUND,
                'date' => now()->toDateString(),
                'reference_note' => $referenceNote,
                'payment_method' => 'wallet',
            ]);
            $trxReference = function_exists('booking_wallet_refund_ledger_trx_reference')
                ? booking_wallet_refund_ledger_trx_reference((string) $ledger->id)
                : ('wallet_refund_ledger:' . $ledger->id);

            $account = Account::where('user_id', $admin_user_id)->first();
            if ($account->balance_pending >= $refundAmount) {
                $account->balance_pending -= $refundAmount;
            }
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['booking_refund'],
                'debit' => $refundAmount,
                'credit' => 0,
                'balance' => $account->balance_pending,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[0]['value'],
                'to_user_account' => null,
                'reference_note' => $trxReference,
            ]);

            $user = lock_customer_user_for_wallet((string) $booking['customer_id']);
            $user = credit_customer_wallet($user, (float) $refundAmount);

            Transaction::create([
                'ref_trx_id' => $primary_transaction->id,
                'booking_id' => $booking['id'],
                'trx_type' => TRX_TYPE['booking_refund'],
                'debit' => 0,
                'credit' => $refundAmount,
                'balance' => $user->wallet_balance,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $booking->customer_id,
                'from_user_account' => null,
                'to_user_account' => 'user_wallet',
                'reference_note' => $trxReference,
            ]);

            send_customer_refund_notification($booking->fresh(['customer']), $refundAmount, 'refund');
        });
    }
}

if (!function_exists('revertBookingWalletRefund')) {
    /**
     * Reverse one wallet refund exactly once: debit customer wallet, restore company pending,
     * delete the ledger row and linked booking_refund transactions.
     *
     * @throws \RuntimeException wallet_refund_not_found|wallet_refund_already_reverted|wallet_refund_not_revertible|insufficient_wallet_balance|wallet_refund_transactions_missing|customer_not_found
     */
    function revertBookingWalletRefund($booking, string $ledgerId): void
    {
        $ledgerId = trim($ledgerId);
        if ($ledgerId === '') {
            throw new \RuntimeException('wallet_refund_not_found');
        }

        DB::transaction(function () use ($booking, $ledgerId) {
            $ledger = LedgerTransaction::query()
                ->where('booking_id', $booking['id'])
                ->whereKey($ledgerId)
                ->lockForUpdate()
                ->first();

            if (! $ledger) {
                throw new \RuntimeException('wallet_refund_already_reverted');
            }
            if (! booking_wallet_refund_is_revertible($ledger)) {
                throw new \RuntimeException('wallet_refund_not_revertible');
            }

            $amount = round((float) $ledger->amount, 2);
            $customer = lock_customer_user_for_wallet((string) $booking['customer_id']);
            if ((float) $customer->wallet_balance + 0.00001 < $amount) {
                throw new \RuntimeException('insufficient_wallet_balance');
            }

            $transactions = booking_wallet_refund_transactions_for_ledger($ledger);
            if ($transactions->isEmpty()) {
                throw new \RuntimeException('wallet_refund_transactions_missing');
            }

            debit_customer_wallet_or_fail($customer, $amount, (string) $booking['id']);

            $hasAdminPendingDebit = $transactions->contains(function ($tx) {
                return (float) ($tx->debit ?? 0) > 0.009
                    && (string) ($tx->from_user_account ?? '') === ACCOUNT_STATES[0]['value'];
            });

            app(AdminBookingDeletionService::class)->reverseAccountsAndDeleteTransactions($transactions);

            if (! $hasAdminPendingDebit) {
                $adminUserId = User::where('user_type', ADMIN_USER_TYPES[0])->first()?->id;
                if ($adminUserId) {
                    $account = Account::where('user_id', $adminUserId)->lockForUpdate()->first();
                    if ($account) {
                        $account->balance_pending = round((float) $account->balance_pending + $amount, 2);
                        $account->save();
                    }
                }
            }

            $ledger->delete();
        });
    }
}

if (!function_exists('revertBookingTransferRefund')) {
    /**
     * Remove one recorded customer transfer refund (UPI / bank). Does not move wallet or account balances.
     *
     * @throws \RuntimeException transfer_refund_not_found|transfer_refund_not_revertible
     */
    function revertBookingTransferRefund($booking, string $ledgerId): void
    {
        $ledgerId = trim($ledgerId);
        if ($ledgerId === '') {
            throw new \RuntimeException('transfer_refund_not_found');
        }

        DB::transaction(function () use ($booking, $ledgerId) {
            $ledger = LedgerTransaction::query()
                ->where('booking_id', $booking['id'])
                ->whereKey($ledgerId)
                ->lockForUpdate()
                ->first();

            if (! $ledger) {
                throw new \RuntimeException('transfer_refund_not_found');
            }
            if (! booking_transfer_refund_is_revertible($ledger)) {
                throw new \RuntimeException('transfer_refund_not_revertible');
            }

            $ledger->delete();
        });
    }
}

if (!function_exists('booking_wallet_refund_transactions_for_ledger')) {
    /**
     * Linked booking_refund transactions for a wallet-refund ledger row.
     * Prefers explicit reference_note link; falls back to chronological pairing for older rows.
     *
     * @return \Illuminate\Support\Collection<int, Transaction>
     */
    function booking_wallet_refund_transactions_for_ledger(LedgerTransaction $ledger): \Illuminate\Support\Collection
    {
        $bookingId = (string) ($ledger->booking_id ?? '');
        $amount = round((float) ($ledger->amount ?? 0), 2);
        if ($bookingId === '' || $amount < 0.01) {
            return collect();
        }

        $linked = Transaction::query()
            ->where('booking_id', $bookingId)
            ->where('trx_type', TRX_TYPE['booking_refund'])
            ->where('reference_note', booking_wallet_refund_ledger_trx_reference((string) $ledger->id))
            ->lockForUpdate()
            ->get();
        if ($linked->isNotEmpty()) {
            return $linked->unique('id')->values();
        }

        $walletLedgers = LedgerTransaction::query()
            ->where('booking_id', $bookingId)
            ->where('reason', LedgerTransaction::REASON_REFUND)
            ->where('type', LedgerTransaction::TYPE_OUT)
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(function (LedgerTransaction $row) use ($amount) {
                return booking_wallet_refund_is_revertible($row)
                    && round((float) $row->amount, 2) === $amount
                    && ! Transaction::query()
                        ->where('booking_id', $row->booking_id)
                        ->where('trx_type', TRX_TYPE['booking_refund'])
                        ->where('reference_note', booking_wallet_refund_ledger_trx_reference((string) $row->id))
                        ->exists();
            })
            ->values();

        $index = $walletLedgers->search(fn (LedgerTransaction $row) => (string) $row->id === (string) $ledger->id);
        if ($index === false) {
            return collect();
        }

        $credits = Transaction::query()
            ->where('booking_id', $bookingId)
            ->where('trx_type', TRX_TYPE['booking_refund'])
            ->where('to_user_account', 'user_wallet')
            ->where('credit', $amount)
            ->where(function ($query) {
                $query->whereNull('reference_note')
                    ->orWhere('reference_note', '')
                    ->orWhere('reference_note', 'wallet_refund');
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $credit = $credits->get($index);
        if (! $credit) {
            return collect();
        }

        $rows = collect([$credit]);
        if (! empty($credit->ref_trx_id)) {
            $primary = Transaction::query()->whereKey($credit->ref_trx_id)->lockForUpdate()->first();
            if ($primary) {
                $rows->prepend($primary);
            }
            $siblings = Transaction::query()
                ->where('ref_trx_id', $credit->ref_trx_id)
                ->lockForUpdate()
                ->get();
            foreach ($siblings as $sibling) {
                if (! $rows->contains(fn ($row) => (string) $row->id === (string) $sibling->id)) {
                    $rows->push($sibling);
                }
            }
        }

        return $rows->unique('id')->values();
    }
}

if (!function_exists('purchaseSubscriptionTransaction')) {
    function purchaseSubscriptionTransaction($amount, $provider_id, $vat)
    {
        $totalAmount = $amount;
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $providerUserId = Provider::where('id', $provider_id)->value('user_id');

        $transactionId = null;

        DB::transaction(function () use ($providerUserId, $totalAmount, $vat, $admin_user_id, &$transactionId) {
            // Admin account update
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->received_balance += $totalAmount;
            $account->save();

            $transaction = Transaction::create([
                'ref_trx_id' => null,
                'trx_type' => TRX_TYPE['subscription_purchase'],
                'debit' => 0,
                'credit' => $totalAmount,
                'balance' => $account->received_balance,
                'from_user_id' => $providerUserId,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            $transactionId = $transaction->id;
        });

        return $transactionId;
    }
}

if (!function_exists('renewSubscriptionTransaction')) {
    function renewSubscriptionTransaction($amount, $provider_id, $vat)
    {
        $totalAmount = $amount;
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $providerUserId = Provider::where('id', $provider_id)->value('user_id');

        // Initialize a variable to store the transaction ID
        $transactionId = null;

        DB::transaction(function () use ($providerUserId, $totalAmount, $vat, $admin_user_id, &$transactionId) {
            // Admin account update
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->received_balance += $totalAmount;
            $account->save();

            // Admin transaction
            $transaction = Transaction::create([
                'ref_trx_id' => null,
                'trx_type' => TRX_TYPE['subscription_renew'],
                'debit' => 0,
                'credit' => $totalAmount,
                'balance' => $account->received_balance,
                'from_user_id' => $providerUserId,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            // Capture the transaction ID
            $transactionId = $transaction->id;
        });

        // Return the transaction ID
        return $transactionId;
    }
}

if (!function_exists('shiftSubscriptionTransaction')) {
    function shiftSubscriptionTransaction($amount, $provider_id, $vat)
    {
        $totalAmount = $amount;
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $providerUserId = Provider::where('id', $provider_id)->value('user_id');

        // Initialize a variable to store the transaction ID
        $transactionId = null;

        DB::transaction(function () use ($providerUserId, $totalAmount, $vat, $admin_user_id, &$transactionId) {
            // Admin account update
            $account = Account::where('user_id', $admin_user_id)->first();
            $account->received_balance += $totalAmount;
            $account->save();

            // Admin transaction
            $transaction = Transaction::create([
                'ref_trx_id' => null,
                'trx_type' => TRX_TYPE['subscription_shift'],
                'debit' => 0,
                'credit' => $totalAmount,
                'balance' => $account->received_balance,
                'from_user_id' => $providerUserId,
                'to_user_id' => $admin_user_id,
                'from_user_account' => null,
                'to_user_account' => ACCOUNT_STATES[1]['value']
            ]);

            // Capture the transaction ID
            $transactionId = $transaction->id;
        });

        // Return the transaction ID
        return $transactionId;
    }
}


if (!function_exists('shiftRefundSubscriptionTransaction')) {
    function shiftRefundSubscriptionTransaction($provider_id): void
    {
        $admin_user_id = User::where('user_type', ADMIN_USER_TYPES[0])->first()->id;
        $providerUserId = Provider::where('id', $provider_id)->value('user_id');

        $packageSubscriber = PackageSubscriber::where('provider_id', $provider_id)->first();
        $packagePrice = $packageSubscriber->package_price - $packageSubscriber->vat_amount;

        $today = Carbon::now();
        $startDate = Carbon::parse($packageSubscriber->package_start_date);
        $endDate = Carbon::parse( $packageSubscriber->package_end_date);
        $packageTotalDays = $startDate->diffInDays($endDate, false) + 1;
        $availableDays = $today->diffInDays($endDate, false) + 1;
        $unitCost = $packagePrice / $packageTotalDays;
        $refundAmount = $availableDays * $unitCost;

        DB::transaction(function () use ($providerUserId, $provider_id, $admin_user_id, $refundAmount) {
            //Admin transaction
            $account = Account::where('user_id', $admin_user_id)->first();
            if ($account->balance_pending >= $refundAmount) {
                $account->received_balance -= $refundAmount;
            }
            $account->save();

            $primary_transaction = Transaction::create([
                'ref_trx_id' => null,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['subscription_refund'],
                'debit' => $refundAmount,
                'credit' => 0,
                'balance' => $account->received_balance,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $admin_user_id,
                'from_user_account' => ACCOUNT_STATES[1]['value'],
                'to_user_account' => null
            ]);

            //provider transaction (receivable)
            $user = Account::where('user_id', $providerUserId)->first();
            $user->account_receivable += $refundAmount;
            $user->save();

            Transaction::create([
                'ref_trx_id' => $primary_transaction->id,
                'booking_id' => null,
                'trx_type' => TRX_TYPE['subscription_refund'],
                'debit' => 0,
                'credit' => $refundAmount,
                'balance' => $user->account_receivable,
                'from_user_id' => $admin_user_id,
                'to_user_id' => $providerUserId,
                'from_user_account' => null,
                'to_user_account' => 'account receivable'
            ]);
        });
    }
}

/**
 * After a disputed reopen refund, post inter-party reconciliation.
 * $providerOwesCompany should be the full amount the provider must remit to the company: refund leg above the
 * company pool plus max(0, final admin commission (full tier) − company customer-cash retained after refund).
 * $companyOwesProvider is the refund leg above the provider pool plus max(0, final provider earning (full tier) −
 * provider customer-cash retained after refund).
 */
if (!function_exists('record_reopen_disputed_refund_reconciliation')) {
    function record_reopen_disputed_refund_reconciliation(
        string $bookingId,
        ?string $providerId,
        float $providerOwesCompany,
        float $companyOwesProvider,
    ): void {
        $providerOwesCompany = round(max(0.0, $providerOwesCompany), 2);
        $companyOwesProvider = round(max(0.0, $companyOwesProvider), 2);
        if ($providerOwesCompany < 0.01 && $companyOwesProvider < 0.01) {
            return;
        }

        $adminUser = User::where('user_type', ADMIN_USER_TYPES[0])->first();
        if (! $adminUser) {
            return;
        }
        $admin_user_id = $adminUser->id;
        $provider_user_id = ($providerId !== null && $providerId !== '')
            ? get_user_id($providerId, PROVIDER_USER_TYPES[0])
            : null;
        if ($provider_user_id === null || $provider_user_id === '') {
            return;
        }

        DB::transaction(function () use (
            $bookingId,
            $admin_user_id,
            $provider_user_id,
            $providerOwesCompany,
            $companyOwesProvider
        ) {
            $adminAccount = Account::where('user_id', $admin_user_id)->lockForUpdate()->first();
            $providerAccount = Account::where('user_id', $provider_user_id)->lockForUpdate()->first();
            if (! $adminAccount || ! $providerAccount) {
                return;
            }

            if ($providerOwesCompany >= 0.01) {
                $providerAccount->account_payable += $providerOwesCompany;
                $providerAccount->save();

                $primary = Transaction::create([
                    'ref_trx_id' => null,
                    'booking_id' => $bookingId,
                    'trx_type' => TRX_TYPE['payable_commission'],
                    'debit' => 0,
                    'credit' => $providerOwesCompany,
                    'balance' => $providerAccount->account_payable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null,
                ]);

                $adminAccount->refresh();
                $adminAccount->account_receivable += $providerOwesCompany;
                $adminAccount->save();

                Transaction::create([
                    'ref_trx_id' => $primary->id,
                    'booking_id' => $bookingId,
                    'trx_type' => TRX_TYPE['receivable_commission'],
                    'debit' => 0,
                    'credit' => $providerOwesCompany,
                    'balance' => $adminAccount->account_receivable,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null,
                ]);
            }

            if ($companyOwesProvider >= 0.01) {
                $providerAccount->refresh();
                $adminAccount->refresh();

                $providerAccount->account_receivable += $companyOwesProvider;
                $providerAccount->save();

                $primary2 = Transaction::create([
                    'ref_trx_id' => null,
                    'booking_id' => $bookingId,
                    'trx_type' => TRX_TYPE['receivable_amount'],
                    'debit' => 0,
                    'credit' => $companyOwesProvider,
                    'balance' => $providerAccount->account_receivable,
                    'from_user_id' => $provider_user_id,
                    'to_user_id' => $admin_user_id,
                    'from_user_account' => ACCOUNT_STATES[3]['value'],
                    'to_user_account' => null,
                ]);

                $adminAccount->account_payable += $companyOwesProvider;
                $adminAccount->save();

                Transaction::create([
                    'ref_trx_id' => $primary2->id,
                    'booking_id' => $bookingId,
                    'trx_type' => TRX_TYPE['payable_amount'],
                    'debit' => 0,
                    'credit' => $companyOwesProvider,
                    'balance' => $adminAccount->account_payable,
                    'from_user_id' => $admin_user_id,
                    'to_user_id' => $provider_user_id,
                    'from_user_account' => ACCOUNT_STATES[2]['value'],
                    'to_user_account' => null,
                ]);
            }
        });
    }
}
