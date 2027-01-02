<?php

namespace Modules\PaymentModule\Services;

use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Services\LeadChangeLogService;
use Modules\LeadManagement\Services\LeadProgressService;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\ProviderManagement\Entities\Provider;
use Modules\TransactionModule\Entities\LedgerTransaction;
use Modules\UserManagement\Entities\User;

final class PaymentLinkSettlementService
{
    /**
     * @return array{payer_type: string, payer_id: string, context_type: string|null, context_id: string|null, amount: float, purpose: string}
     */
    public function resolveCreateInput(array $input): array
    {
        $purpose = (string) ($input['purpose'] ?? '');
        $amount = round((float) ($input['amount'] ?? 0), 2);

        return match ($purpose) {
            PaymentLink::PURPOSE_BOOKING => $this->resolveBookingInput($input, $amount),
            PaymentLink::PURPOSE_LEAD => $this->resolveLeadInput($input, $amount),
            PaymentLink::PURPOSE_PROVIDER => $this->resolveProviderInput($input, $amount),
            default => throw ValidationException::withMessages([
                'purpose' => translate('Payment_link_purpose_required'),
            ]),
        };
    }

    public function markLeadLinkSent(PaymentLink $link): void
    {
        if ($link->purpose !== PaymentLink::PURPOSE_LEAD || ! $link->context_id) {
            return;
        }

        $lead = Lead::query()->find($link->context_id);
        if (! $lead) {
            return;
        }

        $progress = app(LeadProgressService::class)->ensure($lead);
        if (! $progress || in_array((string) $progress->advance_status, ['paid', 'waived', 'pay_on_site', 'requested', 'qr_sent'], true)) {
            return;
        }

        $old = (string) ($progress->advance_status ?: 'not_asked');
        $progress->advance_status = 'requested';
        if ($link->note) {
            $progress->advance_note = $link->note;
        }
        $progress->save();
        $this->logLeadAdvance($lead, $old, 'requested');
    }

    public function latestLeadConfirmationLink(Lead $lead): ?PaymentLink
    {
        if (! Schema::hasTable('payment_links')) {
            return null;
        }

        return PaymentLink::query()
            ->where('purpose', PaymentLink::PURPOSE_LEAD)
            ->where('context_type', 'lead')
            ->where('context_id', (string) $lead->id)
            ->latest('created_at')
            ->latest('id')
            ->first();
    }

    public function syncLeadConfirmation(Lead $lead): ?PaymentLink
    {
        $link = $this->latestLeadConfirmationLink($lead);
        if (! $link) {
            return null;
        }

        if (in_array($link->status, [PaymentLink::STATUS_PENDING, PaymentLink::STATUS_EXPIRED], true)) {
            $link = app(PaymentLinkService::class)->syncFromPaymentRequest(
                app(PaymentLinkService::class)->refreshStatus($link)
            );
        }

        if ($link->status === PaymentLink::STATUS_PAID) {
            $this->markLeadConfirmationPaid($link);
        }

        return $link->fresh() ?? $link;
    }

    /**
     * @return array{advance_status: string, link_status: string|null, share_url: string|null, amount: float|null, paid: bool}
     */
    public function leadConfirmationStatus(Lead $lead): array
    {
        $link = $this->syncLeadConfirmation($lead);
        $progress = app(LeadProgressService::class)->ensure($lead);
        $advance = (string) ($progress?->advance_status ?: 'not_asked');

        return [
            'advance_status' => $advance,
            'link_status' => $link?->status,
            'share_url' => $link && $link->isPending() ? $link->shareUrl() : ($link?->shareUrl()),
            'amount' => $link ? round((float) $link->amount, 2) : null,
            'paid' => $advance === 'paid' || ($link && $link->status === PaymentLink::STATUS_PAID),
        ];
    }

    public function settlePaidLink(PaymentLink $link, string $transactionId): ?string
    {
        $purpose = $link->purpose ?: ($link->payer_type === PaymentLink::PAYER_PROVIDER
            ? PaymentLink::PURPOSE_PROVIDER
            : PaymentLink::PURPOSE_CUSTOMER);

        return match ($purpose) {
            PaymentLink::PURPOSE_BOOKING => $this->applyBookingPayment($link, $transactionId),
            PaymentLink::PURPOSE_LEAD => $this->settleLeadConfirmation($link, $transactionId),
            PaymentLink::PURPOSE_PROVIDER => $this->collectFromProvider($link, $transactionId),
            default => $this->recordStandaloneCustomerReceipt($link, $transactionId),
        };
    }

    public function applyLeadConfirmationToBooking(Booking $booking): void
    {
        if (! $booking->lead_id) {
            return;
        }

        $link = PaymentLink::query()
            ->where('purpose', PaymentLink::PURPOSE_LEAD)
            ->where('context_type', 'lead')
            ->where('context_id', (string) $booking->lead_id)
            ->where('status', PaymentLink::STATUS_PAID)
            ->whereNull('applied_booking_id')
            ->latest('paid_at')
            ->first();

        if (! $link) {
            return;
        }

        $this->attachPaidLinkToBooking($link, $booking, (string) ($link->razorpay_payment_id ?? ''));
    }

    public function bookingCanReceivePayment(Booking $booking): bool
    {
        if (! empty($booking->reopen_disputed_snapshot) && is_array($booking->reopen_disputed_snapshot)) {
            return false;
        }

        if (method_exists($booking, 'isLossMakingFinancialSettlement') && $booking->isLossMakingFinancialSettlement()) {
            return false;
        }

        $status = strtolower(trim((string) ($booking->booking_status ?? '')));
        $remaining = $this->bookingRemainingDue($booking);

        return in_array($status, ['pending', 'accepted', 'ongoing'], true)
            || ($status === 'on_hold' && function_exists('booking_on_hold_is_after_visit_from_ongoing') && booking_on_hold_is_after_visit_from_ongoing($booking))
            || ($status === 'completed' && $remaining > 0.009);
    }

    public function bookingRemainingDue(Booking $booking): float
    {
        if (function_exists('get_booking_admin_add_payment_remaining_amount')) {
            return round((float) get_booking_admin_add_payment_remaining_amount($booking), 2);
        }

        return 0.0;
    }

    public function confirmationAmount(): float
    {
        return function_exists('booking_confirmation_amount_per_service')
            ? round((float) booking_confirmation_amount_per_service(), 2)
            : 100.0;
    }

    public function providerPayable(string $providerId): float
    {
        $provider = Provider::query()->with('owner.account')->find($providerId);
        $payable = (float) ($provider?->owner?->account?->account_payable ?? 0);

        return round(max(0.0, $payable), 2);
    }

    /**
     * @return array{payer_type: string, payer_id: string, context_type: string|null, context_id: string|null, amount: float, purpose: string}
     */
    private function resolveBookingInput(array $input, float $amount): array
    {
        $bookingId = trim((string) ($input['booking_id'] ?? $input['context_id'] ?? ''));
        $booking = Booking::query()->with(['customer', 'booking_partial_payments'])->find($bookingId);
        if (! $booking) {
            throw ValidationException::withMessages(['booking_id' => translate('Booking_not_found')]);
        }
        if (! $this->bookingCanReceivePayment($booking)) {
            throw ValidationException::withMessages(['booking_id' => translate('Payment_link_booking_cannot_receive')]);
        }

        $remaining = $this->bookingRemainingDue($booking);
        if ($remaining < 1) {
            throw ValidationException::withMessages(['amount' => translate('Payment_link_booking_already_paid')]);
        }
        if ($amount <= 0) {
            $amount = $remaining;
        }
        if ($amount - $remaining > 0.009) {
            throw ValidationException::withMessages([
                'amount' => translate('Amount cannot exceed the due amount. Due amount').': '.with_currency_symbol($remaining),
            ]);
        }
        if (! $booking->customer_id) {
            throw ValidationException::withMessages(['booking_id' => translate('Customer_not_found')]);
        }

        return [
            'purpose' => PaymentLink::PURPOSE_BOOKING,
            'payer_type' => PaymentLink::PAYER_CUSTOMER,
            'payer_id' => (string) $booking->customer_id,
            'context_type' => 'booking',
            'context_id' => (string) $booking->id,
            'amount' => $amount,
        ];
    }

    /**
     * @return array{payer_type: string, payer_id: string, context_type: string|null, context_id: string|null, amount: float, purpose: string}
     */
    private function resolveLeadInput(array $input, float $amount): array
    {
        $leadId = trim((string) ($input['lead_id'] ?? $input['context_id'] ?? ''));
        $lead = Lead::query()->find($leadId);
        if (! $lead || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            throw ValidationException::withMessages(['lead_id' => translate('Lead_is_not_a_customer_type')]);
        }

        $progress = app(LeadProgressService::class)->ensure($lead);
        if ($progress && in_array((string) $progress->advance_status, ['paid', 'waived', 'pay_on_site'], true)) {
            throw ValidationException::withMessages(['lead_id' => translate('Payment_link_lead_confirmation_already_done')]);
        }

        $pending = PaymentLink::query()
            ->where('purpose', PaymentLink::PURPOSE_LEAD)
            ->where('context_type', 'lead')
            ->where('context_id', (string) $lead->id)
            ->where('status', PaymentLink::STATUS_PENDING)
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages(['lead_id' => translate('Payment_link_lead_already_pending')]);
        }

        if ($amount <= 0) {
            $amount = $this->confirmationAmount();
        }

        $customer = $this->customerForLead($lead);

        return [
            'purpose' => PaymentLink::PURPOSE_LEAD,
            'payer_type' => PaymentLink::PAYER_CUSTOMER,
            'payer_id' => (string) $customer->id,
            'context_type' => 'lead',
            'context_id' => (string) $lead->id,
            'amount' => $amount,
        ];
    }

    /**
     * @return array{payer_type: string, payer_id: string, context_type: string|null, context_id: string|null, amount: float, purpose: string}
     */
    private function resolveProviderInput(array $input, float $amount): array
    {
        $providerId = trim((string) ($input['payer_id'] ?? $input['provider_id'] ?? ''));
        $provider = Provider::query()->where('id', $providerId)->first();
        if (! $provider) {
            throw ValidationException::withMessages(['payer_id' => translate('Provider_not_found')]);
        }

        return [
            'purpose' => PaymentLink::PURPOSE_PROVIDER,
            'payer_type' => PaymentLink::PAYER_PROVIDER,
            'payer_id' => (string) $provider->id,
            'context_type' => 'provider',
            'context_id' => (string) $provider->id,
            'amount' => $amount,
        ];
    }

    /**
     * @return array{payer_type: string, payer_id: string, context_type: string|null, context_id: string|null, amount: float, purpose: string}
     */
    private function resolveCustomerInput(array $input, float $amount): array
    {
        $payerId = trim((string) ($input['payer_id'] ?? ''));
        if ($payerId === '') {
            throw ValidationException::withMessages(['payer_id' => translate('Customer_not_found')]);
        }

        return [
            'purpose' => PaymentLink::PURPOSE_CUSTOMER,
            'payer_type' => PaymentLink::PAYER_CUSTOMER,
            'payer_id' => $payerId,
            'context_type' => $input['context_type'] ?? null,
            'context_id' => isset($input['context_id']) ? (string) $input['context_id'] : null,
            'amount' => $amount,
        ];
    }

    private function customerForLead(Lead $lead): User
    {
        if (\Modules\LeadManagement\Support\LeadBookingPhone::needsIndianNumber($lead)) {
            throw ValidationException::withMessages(['lead_id' => translate('This lead uses a foreign number. Enter an Indian mobile number to create the booking.')]);
        }

        $bookingPhone = \Modules\LeadManagement\Support\LeadBookingPhone::customerPhone($lead);
        $customer = User::findByContactPhoneScoped($bookingPhone, CUSTOMER_USER_TYPES);
        if ($customer) {
            return $customer;
        }

        if (class_exists(\App\Support\ProviderPhone::class)
            && ! \App\Support\ProviderPhone::isAcceptableCustomerPhone($bookingPhone)) {
            throw ValidationException::withMessages(['lead_id' => translate('Please enter a valid 10-digit Indian mobile number, or a foreign number starting with + and the country code.')]);
        }

        $customer = new User();
        $customer->first_name = $lead->name ?: translate('Customer');
        $customer->last_name = '';
        $customer->phone = $bookingPhone;
        $customer->email = null;
        $customer->profile_image = 'default.png';
        $customer->gender = 'male';
        $customer->password = bcrypt((string) config('app.default_customer_password', '12345678'));
        $customer->user_type = 'customer';
        $customer->customer_app_access = true;
        $customer->is_active = 1;
        $customer->save();

        return $customer;
    }

    private function applyBookingPayment(PaymentLink $link, string $transactionId): ?string
    {
        $booking = Booking::query()->with('booking_partial_payments')->find($link->context_id);
        if (! $booking) {
            return $this->recordStandaloneCustomerReceipt($link, $transactionId);
        }

        return $this->attachPaidLinkToBooking($link, $booking, $transactionId);
    }

    private function settleLeadConfirmation(PaymentLink $link, string $transactionId): ?string
    {
        $ledgerId = $this->recordStandaloneCustomerReceipt($link, $transactionId);
        $this->markLeadConfirmationPaid($link);

        $booking = Booking::query()->where('lead_id', $link->context_id)->latest()->first();
        if ($booking) {
            $this->attachPaidLinkToBooking($link->fresh() ?? $link, $booking, $transactionId);
            $link->refresh();

            return $link->ledger_transaction_id ?: $ledgerId;
        }

        return $ledgerId;
    }

    private function markLeadConfirmationPaid(PaymentLink $link): void
    {
        $lead = Lead::query()->find($link->context_id);
        if (! $lead) {
            return;
        }

        $progress = app(LeadProgressService::class)->ensure($lead);
        if (! $progress instanceof LeadProgress) {
            return;
        }
        if (in_array((string) $progress->advance_status, ['paid', 'waived', 'pay_on_site'], true)) {
            return;
        }

        $old = (string) ($progress->advance_status ?: 'not_asked');
        $progress->advance_status = 'paid';
        $progress->advance_note = trim(($link->note ? $link->note.' · ' : '').($link->razorpay_payment_id ?: $link->share_token));
        $progress->save();
        $this->logLeadAdvance($lead, $old, 'paid');
    }

    private function attachPaidLinkToBooking(PaymentLink $link, Booking $booking, string $transactionId): ?string
    {
        $booking->loadMissing('booking_partial_payments');
        $txn = $this->truncateTxn($transactionId !== '' ? $transactionId : (string) ($link->razorpay_payment_id ?? ''));

        if ($txn !== '') {
            $existingPartial = $booking->booking_partial_payments
                ->first(fn ($partial) => (string) ($partial->transaction_id ?? '') === $txn);
            if ($existingPartial) {
                $this->markLinkApplied($link, $booking, (string) $existingPartial->id, $link->ledger_transaction_id);
                $this->attachLedgerToBooking($link, $booking, (string) $existingPartial->id);

                return $link->ledger_transaction_id;
            }
        }

        $remaining = $this->bookingRemainingDue($booking);
        $amount = round((float) $link->amount, 2);
        if ($remaining < 0.01) {
            $this->markLinkApplied($link, $booking, null, $link->ledger_transaction_id);
            $this->attachLedgerToBooking($link, $booking, null);

            return $link->ledger_transaction_id;
        }

        $applyAmount = round(min($amount, $remaining), 2);
        $payableCap = function_exists('get_booking_payable_total_for_partial_dues')
            ? round((float) get_booking_payable_total_for_partial_dues($booking), 2)
            : $applyAmount;
        $paidAfter = round((function_exists('get_booking_total_paid') ? (float) get_booking_total_paid($booking) : 0) + $applyAmount, 2);
        $dueAfter = round(max(0.0, $payableCap - $paidAfter), 2);

        $partial = $booking->booking_partial_payments()->create([
            'paid_with' => 'razor_pay',
            'transaction_id' => $txn !== '' ? $txn : null,
            'paid_amount' => $applyAmount,
            'due_amount' => $dueAfter,
            'received_by' => 'company',
        ]);

        $ledgerId = $link->ledger_transaction_id;
        if ($ledgerId && Schema::hasTable('ledger_transactions')) {
            LedgerTransaction::query()->where('id', $ledgerId)->update([
                'booking_id' => $booking->id,
                'booking_partial_payment_id' => $partial->id,
                'payment_method' => 'razor_pay',
                'received_by' => LedgerTransaction::RECEIVED_BY_COMPANY,
            ]);
        } elseif (function_exists('ledger_record_in')) {
            $ledger = ledger_record_in([
                'amount' => $applyAmount,
                'transaction_id' => $txn !== '' ? $txn : null,
                'booking_id' => $booking->id,
                'payment_method' => 'razor_pay',
                'reference_note' => $this->receiptNote($link),
                'date' => now()->toDateString(),
                'received_by' => LedgerTransaction::RECEIVED_BY_COMPANY,
                'created_by' => $link->created_by,
                'booking_partial_payment_id' => $partial->id,
            ]);
            $ledgerId = (string) $ledger->id;
        }

        $fresh = $booking->fresh(['booking_partial_payments']);
        if ($fresh && function_exists('get_booking_total_paid') && function_exists('get_booking_payable_total_for_partial_dues')) {
            $totalPaidAfter = get_booking_total_paid($fresh);
            $cap = round((float) get_booking_payable_total_for_partial_dues($fresh), 2);
            if ($totalPaidAfter + 0.00001 >= $cap) {
                $fresh->is_paid = 1;
                $fresh->save();
            }
        }

        if (function_exists('send_booking_payment_collected_notifications')) {
            $notifyBooking = Booking::query()->with(['customer', 'provider.owner'])->find($booking->id);
            if ($notifyBooking) {
                send_booking_payment_collected_notifications($notifyBooking, $applyAmount, 'company');
            }
        }

        $this->markLinkApplied($link, $booking, (string) $partial->id, $ledgerId);

        return $ledgerId;
    }

    private function attachLedgerToBooking(PaymentLink $link, Booking $booking, ?string $partialId): void
    {
        if (! $link->ledger_transaction_id || ! Schema::hasTable('ledger_transactions')) {
            return;
        }

        LedgerTransaction::query()->where('id', $link->ledger_transaction_id)->update([
            'booking_id' => $booking->id,
            'booking_partial_payment_id' => $partialId,
        ]);
    }

    private function markLinkApplied(PaymentLink $link, Booking $booking, ?string $partialId, ?string $ledgerId): void
    {
        $link->applied_booking_id = $booking->id;
        $link->booking_partial_payment_id = $partialId;
        if ($ledgerId) {
            $link->ledger_transaction_id = $ledgerId;
        }
        $link->save();
    }

    private function collectFromProvider(PaymentLink $link, string $transactionId): ?string
    {
        $txn = $this->truncateTxn($transactionId);
        $note = $this->receiptNote($link);

        $provider = Provider::query()->with('owner.account')->find($link->payer_id);
        if (! $provider || ! $provider->owner?->account) {
            throw new \RuntimeException('Provider account not found for payment link collection');
        }

        if (function_exists('collectCashTransaction')) {
            collectCashTransaction(
                (string) $link->payer_id,
                round((float) $link->amount, 2),
                $txn !== '' ? $txn : null,
                $note,
                'razor_pay',
                true,
                $link->created_by,
            );
        }

        if ($txn !== '' && Schema::hasTable('ledger_transactions')) {
            return LedgerTransaction::query()
                ->where('transaction_id', $txn)
                ->where('provider_id', $link->payer_id)
                ->latest()
                ->value('id');
        }

        return null;
    }

    private function recordStandaloneCustomerReceipt(PaymentLink $link, string $transactionId): ?string
    {
        $amount = round((float) $link->amount, 2);
        $txn = $this->truncateTxn($transactionId);
        $note = $this->receiptNote($link);

        if (Schema::hasTable('accounts') && Schema::hasTable('transactions') && Schema::hasTable('users')) {
            $adminUserId = User::query()->where('user_type', ADMIN_USER_TYPES[0])->value('id');
            if ($adminUserId) {
                $account = \Modules\TransactionModule\Entities\Account::query()->where('user_id', $adminUserId)->first();
                if ($account) {
                    $account->balance_pending = (float) $account->balance_pending + $amount;
                    $account->save();

                    \Modules\TransactionModule\Entities\Transaction::query()->create([
                        'ref_trx_id' => null,
                        'booking_id' => null,
                        'trx_type' => TRX_TYPE['received_amount'],
                        'company_flow' => \Modules\TransactionModule\Entities\Transaction::FLOW_IN,
                        'debit' => 0,
                        'credit' => $amount,
                        'balance' => $account->balance_pending,
                        'from_user_id' => $link->payer_id,
                        'to_user_id' => $adminUserId,
                        'from_user_account' => null,
                        'to_user_account' => ACCOUNT_STATES[0]['value'] ?? null,
                    ]);
                }
            }
        }

        if (! Schema::hasTable('ledger_transactions') || ! function_exists('ledger_record_in')) {
            return null;
        }

        if ($txn !== '') {
            $existing = LedgerTransaction::query()->where('transaction_id', $txn)->where('type', LedgerTransaction::TYPE_IN)->first();
            if ($existing) {
                return (string) $existing->id;
            }
        }

        $ledger = ledger_record_in([
            'amount' => $amount,
            'transaction_id' => $txn !== '' ? $txn : null,
            'booking_id' => null,
            'provider_id' => null,
            'payment_method' => 'razor_pay',
            'date' => now()->toDateString(),
            'received_by' => LedgerTransaction::RECEIVED_BY_COMPANY,
            'reference_note' => $note,
            'created_by' => $link->created_by,
        ]);

        return (string) $ledger->id;
    }

    private function receiptNote(PaymentLink $link): string
    {
        $parts = ['Payment link'];
        if ($link->purpose === PaymentLink::PURPOSE_BOOKING) {
            $parts[] = 'booking';
        } elseif ($link->purpose === PaymentLink::PURPOSE_LEAD) {
            $parts[] = 'lead confirmation';
        } elseif ($link->purpose === PaymentLink::PURPOSE_PROVIDER) {
            $parts[] = 'provider collection';
        }
        if ($link->note) {
            $parts[] = $link->note;
        }
        $parts[] = $link->payer_name;

        return trim(implode(' · ', array_filter($parts)));
    }

    private function logLeadAdvance(Lead $lead, string $old, string $new): void
    {
        if ($old === $new || ! class_exists(LeadChangeLogService::class)) {
            return;
        }

        app(LeadChangeLogService::class)->record($lead->id, [
            'progress_advance' => [
                'label' => 'Advance_payment',
                'old' => C::label(C::ADVANCE, $old),
                'new' => C::label(C::ADVANCE, $new),
            ],
        ]);
    }

    private function truncateTxn(string $transactionId): string
    {
        if (class_exists(\Modules\BookingModule\Services\AdminCompanyInflowPaymentService::class)) {
            return \Modules\BookingModule\Services\AdminCompanyInflowPaymentService::truncateLedgerTransactionIdField($transactionId);
        }

        return substr($transactionId, 0, 100);
    }
}
