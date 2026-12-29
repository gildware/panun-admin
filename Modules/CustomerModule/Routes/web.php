<?php

use Illuminate\Support\Facades\Route;
use Modules\CustomerModule\Http\Controllers\Web\Admin\LoyaltyPointController;
use Modules\CustomerModule\Http\Controllers\Web\Admin\ReferralEarningController;
use Modules\CustomerModule\Http\Controllers\Web\Admin\WelcomeBonusController;
use Modules\CustomerModule\Http\Controllers\Web\Admin\WalletController;
use Modules\CustomerModule\Http\Controllers\Web\Admin\SubscribeNewsletterController;
use Modules\CustomerModule\Http\Controllers\Web\Admin\CustomerController;
use Modules\CustomerModule\Http\Controllers\Web\Admin\CustomerHomeCacheController;
use Modules\CustomerModule\Http\Controllers\PagesController;

Route::get('about-us', [PagesController::class, 'aboutUs'])->name('about-us');
Route::get('privacy-policy', [PagesController::class, 'privacyPolicy'])->name('privacy-policy');
Route::get('terms-and-conditions', [PagesController::class, 'termsAndConditions'])->name('terms-and-conditions');
Route::get('refund-policy', [PagesController::class, 'refundPolicy'])->name('refund-policy');
Route::get('return-policy', [PagesController::class, 'returnPolicy'])->name('return-policy');
Route::get('cancellation-policy', [PagesController::class, 'cancellationPolicy'])->name('cancellation-policy');


Route::group(['prefix' => 'admin', 'as' => 'admin.', 'namespace' => 'Web\Admin', 'middleware' => ['admin']], function () {
    Route::get('customer/home-cache/status', [CustomerHomeCacheController::class, 'status'])->name('customer.home-cache.status');
    Route::post('customer/home-cache/reset', [CustomerHomeCacheController::class, 'resetAndWarm'])->name('customer.home-cache.reset');

    Route::group(['prefix' => 'customer', 'as' => 'customer.'], function () {
        Route::any('list', [CustomerController::class, 'index'])->name('index');
        Route::get('top-customers', [CustomerController::class, 'topCustomers'])->name('top-customers');
        Route::any('create', [CustomerController::class, 'create'])->name('create');
        Route::post('store', [CustomerController::class, 'store'])->name('store');
        Route::post('quick-store', [CustomerController::class, 'quickStore'])->name('quick-store');
        Route::get('{id}/addresses/{addressId}', [CustomerController::class, 'quickShowAddress'])->name('address-quick-show');
        Route::put('{id}/addresses/{addressId}', [CustomerController::class, 'quickUpdateAddress'])->name('address-quick-update');
        Route::get('{id}/addresses', [CustomerController::class, 'addresses'])->name('addresses');
        Route::post('{id}/addresses', [CustomerController::class, 'quickStoreAddress'])->name('address-quick-store');
        Route::any('detail/{id}', [CustomerController::class, 'show'])->name('detail');
        Route::post('detail/{id}/other-phone', [CustomerController::class, 'storeOtherPhone'])->name('other-phone.store');
        Route::post('detail/{id}/other-phone/remove', [CustomerController::class, 'destroyOtherPhone'])->name('other-phone.destroy');
        Route::post('detail/{id}/whatsapp/customer-payment-reminder/preview', [CustomerController::class, 'whatsappCustomerPaymentReminderPreview'])->name('detail.whatsapp.customer_payment_reminder.preview');
        Route::post('detail/{id}/whatsapp/customer-payment-reminder/send', [CustomerController::class, 'whatsappCustomerPaymentReminderSend'])->name('detail.whatsapp.customer_payment_reminder.send');
        Route::get('edit/{id}', [CustomerController::class, 'edit'])->name('edit');
        Route::put('update/{id}', [CustomerController::class, 'update'])->name('update');
        Route::any('status-update/{id}', [CustomerController::class, 'statusUpdate'])->name('status-update');
        Route::delete('delete/{id}', [CustomerController::class, 'destroy'])->name('delete');
        Route::any('download', [CustomerController::class, 'download'])->name('download');

        Route::group(['prefix' => 'wallet', 'as' => 'wallet.'], function () {
            Route::get('add-fund', [WalletController::class, 'addFund'])->name('add-fund');
            Route::post('add-fund', [WalletController::class, 'storeFund']);
            Route::any('report', [WalletController::class, 'getFuncReport'])->name('report');
            Route::any('report/download', [WalletController::class, 'getFuncReportDownload'])->name('report.download');
        });

        Route::group(['prefix' => 'loyalty-point', 'as' => 'loyalty-point.'], function () {
            Route::any('report', [LoyaltyPointController::class, 'getLoyaltyPointReport'])->name('report');
            Route::any('report/download', [LoyaltyPointController::class, 'getLoyaltyPointReportDownload'])->name('report.download');
        });

        Route::group(['prefix' => 'referral-earning', 'as' => 'referral-earning.'], function () {
            Route::any('report', [ReferralEarningController::class, 'report'])->name('report');
            Route::any('report/download', [ReferralEarningController::class, 'reportDownload'])->name('report.download');
        });

        Route::group(['prefix' => 'welcome-bonus', 'as' => 'welcome-bonus.'], function () {
            Route::any('report', [WelcomeBonusController::class, 'report'])->name('report');
            Route::any('report/download', [WelcomeBonusController::class, 'reportDownload'])->name('report.download');
        });

        Route::group(['prefix' => 'newsletter', 'as' => 'newsletter.'], function () {
            Route::get('list', [SubscribeNewsletterController::class, 'index'])->name('index');
            Route::any('download', [SubscribeNewsletterController::class, 'download'])->name('download');
        });
    });
});
