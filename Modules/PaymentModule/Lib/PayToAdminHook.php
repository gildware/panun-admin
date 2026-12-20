<?php

use Modules\BookingModule\Services\AdminCompanyInflowPaymentService;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

if (!function_exists('pay_to_admin_success')) {
    /**
     * @param $data
     * @return void
     */
    function pay_to_admin_success($data): void
    {
        $additional = json_decode($data['additional_data']);
        $provider_id = $additional->provider_id;
        $user = Provider::where('id', $provider_id)->with('owner.account')->first();
        $account = $user->owner->account;
        $receivable = $account->account_receivable;
        $payable = $account->account_payable;

        $amount = $data['payment_amount'];
        $providerUserId = $user->owner?->id ? (string) $user->owner->id : null;
        $gatewayTxnId = AdminCompanyInflowPaymentService::truncateLedgerTransactionIdField((string) ($data['transaction_id'] ?? ''));
        $gatewayMethod = trim((string) ($data['payment_method'] ?? ''));

        if ($payable > $receivable && $receivable != 0) {
            //adjust
            withdrawRequestAcceptForAdjustTransaction($user->owner?->id, $receivable);
            collectCashTransaction(
                $provider_id,
                $receivable,
                null,
                translate('ledger_ref_provider_adjusted_receivable'),
                null,
                true,
                $providerUserId,
            );
        }

        //pay to admin
        collectCashTransaction(
            $provider_id,
            $amount,
            $gatewayTxnId !== '' ? $gatewayTxnId : null,
            translate('ledger_ref_provider_paid_online'),
            $gatewayMethod !== '' ? $gatewayMethod : null,
            true,
            $providerUserId,
        );

        $user = Provider::where('id', $provider_id)->first();
        if ($user) {
            provider_apply_cash_limit_suspension_for_provider($user);
        }
        $data_info = [
            'provider_name' => $user?->company_name
        ];
        $title =  with_currency_symbol($amount) . ' ' . get_push_notification_message('admin_payable', 'provider_notification', $user?->owner?->current_language_key);
        $description = get_push_notification_description('admin_payable', 'provider_notification', $user?->owner?->current_language_key);
        if (user_has_fcm_devices($user?->owner) && $title) {
            device_notification_for_user($user->owner, $title, $description, null, null, 'admin_pay', null, $user->id, $data_info);
        }
    }
}

if (!function_exists('pay_to_admin_fail')) {
    /**
     * @param $data
     * @return void
     */
    function pay_to_admin_fail($data): void
    {
        //
    }
}
