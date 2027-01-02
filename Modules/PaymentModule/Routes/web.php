<?php

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Modules\PaymentModule\Http\Controllers\PaytmController;
use Modules\PaymentModule\Http\Controllers\PaymentController;
use Modules\PaymentModule\Http\Controllers\PaystackController;
use Modules\PaymentModule\Http\Controllers\RazorPayController;
use Modules\PaymentModule\Http\Controllers\RazorpayWebhookController;
use Modules\PaymentModule\Http\Controllers\SenangPayController;
use Modules\PaymentModule\Http\Controllers\FlutterwaveV3Controller;
use Modules\PaymentModule\Http\Controllers\StripePaymentController;
use Modules\PaymentModule\Http\Controllers\SubscriptionPaymentController;
use Modules\PaymentModule\Http\Controllers\Web\Admin\BonusController;
use Modules\PaymentModule\Http\Controllers\SslCommerzPaymentController;
use Modules\PaymentModule\Http\Controllers\PaymentLinkPayController;
use Modules\PaymentModule\Http\Controllers\Web\Admin\PaymentConfigController;
use Modules\PaymentModule\Http\Controllers\Web\Admin\OfflinePaymentController;
use Modules\PaymentModule\Http\Controllers\Web\Admin\PaymentLinkController;
use Modules\PaymentModule\Http\Controllers\Web\Admin\RazorpayPayoutController;


$isPublished = 0;
try {
    $fullData = include('Modules/Gateways/Addon/info.php');
    $isPublished = $fullData['is_published'] == 1 ? 1 : 0;
} catch (\Exception $exception) {}


Route::match(['get', 'post'],'payment', [PaymentController::class, 'index']);
Route::match(['get', 'post'],'payment/subscription', [SubscriptionPaymentController::class, 'index']);

Route::post('payment/razor-pay/webhook', [RazorpayWebhookController::class, 'handle'])
    ->name('razor-pay.webhook')
    ->withoutMiddleware([VerifyCsrfToken::class]);

if (!$isPublished) {
    Route::group(['prefix' => 'payment'], function () {
        Route::match(['get', 'post'],'/', [PaymentController::class, 'index']);

        //SSLCOMMERZ
        Route::group(['prefix' => 'sslcommerz', 'as' => 'sslcommerz.'], function () {
            Route::get('pay', [SslCommerzPaymentController::class, 'index'])->name('pay');
            Route::post('success', [SslCommerzPaymentController::class, 'success']);
            Route::post('failed', [SslCommerzPaymentController::class, 'failed']);
            Route::post('canceled', [SslCommerzPaymentController::class, 'canceled']);
        });

        //STRIPE
        Route::group(['prefix' => 'stripe', 'as' => 'stripe.'], function () {
            Route::get('pay', [StripePaymentController::class, 'index'])->name('pay');
            Route::get('token', [StripePaymentController::class, 'payment_process_3d'])->name('token');
            Route::get('success', [StripePaymentController::class, 'success'])->name('success');
        });

        //RAZOR-PAY
        Route::group(['prefix' => 'razor-pay', 'as' => 'razor-pay.'], function () {
            Route::get('pay', [RazorPayController::class, 'index']);
            Route::post('payment', [RazorPayController::class, 'payment'])->name('payment')->withoutMiddleware([VerifyCsrfToken::class]);
            Route::post('callback', [RazorPayController::class, 'callback'])->name('callback')->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('cancel', [RazorPayController::class, 'cancel'])->name('cancel')->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('create-order', [RazorPayController::class, 'createOrder'])->name('create-order')->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('native-prepare', [RazorPayController::class, 'nativePrepare'])->name('native-prepare')->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('verify-payment', [RazorPayController::class, 'verifyPayment'])->name('verify-payment')->withoutMiddleware([VerifyCsrfToken::class]);
            Route::any('payment-status', [RazorPayController::class, 'paymentStatus'])->name('payment-status')->withoutMiddleware([VerifyCsrfToken::class]);
            Route::post('webhook', [RazorpayWebhookController::class, 'handle'])->name('webhook')->withoutMiddleware([VerifyCsrfToken::class]);
        });

        //SENANG-PAY
        Route::group(['prefix' => 'senang-pay', 'as' => 'senang-pay.'], function () {
            Route::get('pay', [SenangPayController::class, 'index']);
            Route::any('callback', [SenangPayController::class, 'return_senang_pay']);
        });

        //PAYTM
        Route::group(['prefix' => 'paytm', 'as' => 'paytm.'], function () {
            Route::get('pay', [PaytmController::class, 'payment']);
            Route::any('response', [PaytmController::class, 'response'])->name('response');
        });

        //FLUTTERWAVE
        Route::group(['prefix' => 'flutterwave-v3', 'as' => 'flutterwave-v3.'], function () {
            Route::get('pay', [FlutterwaveV3Controller::class, 'initialize'])->name('pay');
            Route::get('callback', [FlutterwaveV3Controller::class, 'callback'])->name('callback');
        });

        //PAYSTACK
        Route::group(['prefix' => 'paystack', 'as' => 'paystack.'], function () {
            Route::get('pay', [PaystackController::class, 'index'])->name('pay');
            Route::post('payment', [PaystackController::class, 'redirectToGateway'])->name('payment');
            Route::get('callback', [PaystackController::class, 'handleGatewayCallback'])->name('callback');
        });
    });
}

Route::get('payment-success', [PaymentController::class, 'success'])->name('payment-success');
Route::get('payment-fail', [PaymentController::class, 'fail'])->name('payment-fail');

Route::get('pay/{token}', [PaymentLinkPayController::class, 'show'])->name('payment-link.pay');
Route::get('pay/{token}/done', [PaymentLinkPayController::class, 'done'])->name('payment-link.done');
Route::post('pay/{token}/create-order', [PaymentLinkPayController::class, 'createOrder'])
    ->name('payment-link.create-order')
    ->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('pay/{token}/verify', [PaymentLinkPayController::class, 'verify'])->name('payment-link.verify');

/** Admin */
Route::group(['prefix' => 'admin', 'as' => 'admin.', 'namespace' => 'Web\Admin', 'middleware' => ['admin']], function () {
    Route::group(['prefix' => 'configuration', 'as' => 'configuration.'], function () {
        Route::put('payment-set', [PaymentConfigController::class, 'setPaymentConfig'])->name('payment-set');
        Route::post('update-payment-status/{gateway}/{status}', [PaymentConfigController::class, 'UpdateStatus'])->name('update-payment-status');

        Route::group(['prefix' => 'offline-payment', 'as'=>'offline-payment.'], function () {
            Route::any('list', [OfflinePaymentController::class, 'methodList'])->name('list');
            Route::get('create', [OfflinePaymentController::class, 'methodCreate'])->name('create');
            Route::post('store', [OfflinePaymentController::class, 'methodStore'])->name('store');
            Route::get('edit/{id}', [OfflinePaymentController::class, 'methodEdit'])->name('edit');
            Route::put('update', [OfflinePaymentController::class, 'methodUpdate'])->name('update');
            Route::delete('delete/{id}', [OfflinePaymentController::class, 'methodDestroy'])->name('delete');
            Route::any('status-update/{id}', [OfflinePaymentController::class, 'statusUpdate'])->name('status-update');
        });
    });

    Route::group(['prefix' => 'bonus', 'as' => 'bonus.'], function () {
        Route::any('list', [BonusController::class, 'list'])->name('list');
        Route::get('create', [BonusController::class, 'create'])->name('create');
        Route::post('store', [BonusController::class, 'store'])->name('store');
        Route::get('edit/{id}', [BonusController::class, 'edit'])->name('edit');
        Route::put('update/{id}', [BonusController::class, 'update'])->name('update');
        Route::delete('delete/{id}', [BonusController::class, 'destroy'])->name('delete');
        Route::any('status-update/{id}', [BonusController::class, 'statusUpdate'])->name('status-update');
        Route::any('download', [BonusController::class, 'download'])->name('download');
    });

    Route::get('payments', [PaymentLinkController::class, 'index'])->name('payments.index');
    Route::post('payments/refund', [PaymentLinkController::class, 'refund'])->name('payments.refund');
    Route::post('payments/payouts', [RazorpayPayoutController::class, 'store'])->name('payments.payouts.store');
    Route::post('payments/payouts/settings', [RazorpayPayoutController::class, 'saveSettings'])->name('payments.payouts.settings');
    Route::post('payments/payouts/recheck', [RazorpayPayoutController::class, 'recheck'])->name('payments.payouts.recheck');
    Route::get('payments/payouts/customer/{id}', [RazorpayPayoutController::class, 'customer'])->name('payments.payouts.customer');
    Route::post('payments/payouts/{id}/refresh', [RazorpayPayoutController::class, 'refresh'])->name('payments.payouts.refresh');
    Route::post('payments/payouts/{id}/cancel', [RazorpayPayoutController::class, 'cancel'])->name('payments.payouts.cancel');

    Route::group(['prefix' => 'payment-links', 'as' => 'payment-links.'], function () {
        Route::get('/', function () {
            return redirect()->route('admin.payments.index', array_merge(request()->query(), [
                'tab' => request('tab', 'generate'),
            ]));
        })->name('index');
        Route::post('/', [PaymentLinkController::class, 'store'])->name('store');
        Route::get('search-customers', [PaymentLinkController::class, 'searchCustomers'])->name('search-customers');
        Route::get('search-providers', [PaymentLinkController::class, 'searchProviders'])->name('search-providers');
        Route::get('search-bookings', [PaymentLinkController::class, 'searchBookings'])->name('search-bookings');
        Route::get('search-leads', [PaymentLinkController::class, 'searchLeads'])->name('search-leads');
        Route::get('lookup', [PaymentLinkController::class, 'lookup'])->name('lookup');
        Route::get('{id}', [PaymentLinkController::class, 'show'])->name('show');
        Route::post('{id}/cancel', [PaymentLinkController::class, 'cancel'])->name('cancel');
        Route::post('{id}/delete', [PaymentLinkController::class, 'destroy'])->name('delete');
        Route::post('{id}/whatsapp', [PaymentLinkController::class, 'sendWhatsApp'])->name('whatsapp');
    });
});
