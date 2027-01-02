<?php

namespace Modules\PaymentModule\Http\Controllers\Web\Admin;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\PaymentModule\Entities\RazorpayPayout;
use Modules\PaymentModule\Services\RazorpayPayoutService;
use Modules\UserManagement\Entities\User;

class RazorpayPayoutController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly RazorpayPayoutService $payouts,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        $validated = $request->validate([
            'kind' => 'required|in:payout_link,bank,upi',
            'customer_id' => 'nullable|uuid',
            'booking_id' => 'nullable|uuid',
            'recipient_name' => 'nullable|string|max:120',
            'recipient_phone' => 'nullable|string|max:32',
            'recipient_email' => 'nullable|string|max:191',
            'amount' => 'required|numeric|min:1',
            'purpose' => 'nullable|in:refund,cashback,payout',
            'note' => 'nullable|string|max:500',
            'bank_account' => 'nullable|string|max:32',
            'ifsc' => 'nullable|string|max:16',
            'account_holder' => 'nullable|string|max:120',
            'upi_id' => 'nullable|string|max:191',
            'mode' => 'nullable|in:IMPS,NEFT,RTGS,UPI',
        ]);

        try {
            $payout = $this->payouts->send($validated, (string) auth()->id());
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.payments.index', ['tab' => 'payouts'])
                ->withInput()
                ->withErrors($e->errors());
        }

        $message = $payout->kind === RazorpayPayout::KIND_LINK
            ? translate('Payout_link_created')
            : translate('Payout_created');
        if (filled($payout->short_url)) {
            $message .= ' '.$payout->short_url;
        } elseif (filled($payout->razorpay_payout_id)) {
            $message .= ' '.$payout->razorpay_payout_id;
        }

        return redirect()
            ->route('admin.payments.index', ['tab' => 'payouts'])
            ->with('success', $message);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        $validated = $request->validate([
            'account_number' => 'required|string|max:32',
        ], [
            'account_number.required' => translate('RazorpayX_account_number_required'),
        ]);

        try {
            $this->payouts->saveAccountNumber($validated['account_number']);
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.payments.index', ['tab' => 'payouts'])
                ->withInput()
                ->withErrors($e->errors());
        }

        $capability = $this->payouts->capability(true);

        return redirect()
            ->route('admin.payments.index', ['tab' => 'payouts'])
            ->with($capability['ready'] ? 'success' : 'error', $capability['ready']
                ? translate('RazorpayX_settings_saved_ready')
                : $capability['message']);
    }

    public function recheck(): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        $capability = $this->payouts->capability(true);

        return redirect()
            ->route('admin.payments.index', ['tab' => 'payouts'])
            ->with($capability['ready'] ? 'success' : 'error', $capability['message']);
    }

    public function refresh(string $id): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        $payout = RazorpayPayout::query()->findOrFail($id);

        try {
            $payout = $this->payouts->refresh($payout);
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.payments.index', ['tab' => 'payouts'])
                ->withErrors($e->errors());
        }

        return redirect()
            ->route('admin.payments.index', ['tab' => 'payouts'])
            ->with('success', translate('Payout_status_refreshed').': '.$this->payouts->statusLabel((string) $payout->status));
    }

    public function cancel(string $id): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        $payout = RazorpayPayout::query()->findOrFail($id);

        try {
            $this->payouts->cancel($payout);
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.payments.index', ['tab' => 'payouts'])
                ->withErrors($e->errors());
        }

        return redirect()
            ->route('admin.payments.index', ['tab' => 'payouts'])
            ->with('success', translate('Payout_link_cancelled'));
    }

    public function customer(string $id): JsonResponse
    {
        $this->authorize('payment_link_manage');

        $prefill = $this->payouts->customerPrefill($id);
        if ($prefill === null) {
            return response()->json(['ok' => false], 404);
        }

        $customer = User::query()->where('id', $id)->first();

        return response()->json([
            'ok' => true,
            'customer' => $prefill + [
                'text' => trim(($prefill['name'] ?: translate('Customer')).' '.($customer?->phone ? '· '.$customer->phone : '')),
            ],
        ]);
    }
}
