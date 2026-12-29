<?php

use Illuminate\Support\Facades\Route;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\LanguageController;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\Report\Business\OverviewReportController;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\Report\BookingReportController;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\Report\Business\EarningReportController;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\Report\Business\ExpenseReportController;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\Report\TransactionReportController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\CollectCashController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\FeedbackTagConfigController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\ProviderController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\ProviderLiveViewController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\WhatsAppProviderMatchController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\CustomerPerformanceController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\ProviderPerformanceController;
use Modules\ProviderManagement\Http\Controllers\Web\Admin\SubscriptionController;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\ProviderController as ProviderProviderController;
use Modules\ProviderManagement\Http\Controllers\Web\Provider\WithdrawController;


Route::group(['prefix' => 'admin', 'as' => 'admin.', 'namespace' => 'Web\Admin', 'middleware' => ['admin']], function () {
    Route::group(['prefix' => 'provider', 'as' => 'provider.'], function () {
        Route::any('list', [ProviderController::class, 'index'])->name('list');
        Route::get('live-view', [ProviderLiveViewController::class, 'index'])->name('live-view');
        Route::get('whatsapp-match', [WhatsAppProviderMatchController::class, 'index'])->name('whatsapp-match');
        Route::get('whatsapp-match/groups', [WhatsAppProviderMatchController::class, 'manage'])->name('whatsapp-match.groups');
        Route::post('whatsapp-match/groups', [WhatsAppProviderMatchController::class, 'storeGroup'])->name('whatsapp-match.groups.store');
        Route::post('whatsapp-match/groups/update', [WhatsAppProviderMatchController::class, 'updateGroup'])->name('whatsapp-match.groups.update');
        Route::delete('whatsapp-match/groups', [WhatsAppProviderMatchController::class, 'destroyGroup'])->name('whatsapp-match.groups.destroy');
        Route::get('whatsapp-match/groups/provider-lookup', [WhatsAppProviderMatchController::class, 'providerLookup'])->name('whatsapp-match.groups.provider-lookup');
        Route::get('whatsapp-match/groups/provider-search', [WhatsAppProviderMatchController::class, 'providerSearch'])->name('whatsapp-match.groups.provider-search');
        Route::match(['get', 'post'], 'whatsapp-match/lookup', [WhatsAppProviderMatchController::class, 'lookup'])->name('whatsapp-match.lookup');
        Route::get('top-providers', [ProviderController::class, 'topProviders'])->name('top-providers');
        Route::any('status-update/{id}', [ProviderController::class, 'statusUpdate'])->name('status_update');
        Route::any('service-availability/{id}', [ProviderController::class, 'serviceAvailability'])->name('service_availability');
        Route::any('app-availability/{id}', [ProviderController::class, 'appAvailability'])->name('app_availability');
        Route::any('advertisement-availability/{id}', [ProviderController::class, 'advertisementAvailability'])->name('advertisement_availability');
        Route::any('suspend-update/{id}', [ProviderController::class, 'suspendUpdate'])->name('suspend_update');
        Route::post('commission-update/{id}', [ProviderController::class, 'commissionUpdate'])->name('commission_update');

        Route::get('available-provider', [ProviderController::class, 'availableProviderList'])->name('available-provider-list');
        Route::get('provider-info', [ProviderController::class, 'providerInfo'])->name('provider-info');
        Route::put('reassign-provider/{id}', [ProviderController::class, 'reassignProvider'])->name('reaasign-provider');

        // Internal (employee/admin-only): provider performance feedback -> incidents + status update.
        Route::post('provider-performance-feedback', [ProviderPerformanceController::class, 'storeFeedback'])
            ->name('provider-performance-feedback.store');
        Route::post('provider-performance-feedback/{incident}', [ProviderPerformanceController::class, 'updateFeedback'])
            ->name('provider-performance-feedback.update');
        Route::post('provider-performance-status', [ProviderPerformanceController::class, 'updateManualStatus'])
            ->name('provider-performance-status.update');
        Route::post('customer-performance-feedback', [CustomerPerformanceController::class, 'storeBookingFeedback'])
            ->name('customer-performance-feedback.store');
        Route::post('customer-performance-feedback/{incident}', [CustomerPerformanceController::class, 'updateFeedback'])
            ->name('customer-performance-feedback.update');
        Route::post('customer-performance-status', [CustomerPerformanceController::class, 'updateManualStatus'])
            ->name('customer-performance-status.update');
        Route::post('booking-admin-feedback/skip', [CustomerPerformanceController::class, 'skipBookingAdminFeedback'])
            ->name('booking-admin-feedback.skip');
        Route::get('feedback-tags', [FeedbackTagConfigController::class, 'index'])->name('feedback-tags.index');
        Route::post('feedback-tags', [FeedbackTagConfigController::class, 'update'])->name('feedback-tags.update');

        Route::get('create', [ProviderController::class, 'create'])->name('create');
        Route::post('create/subcategories-for-zone', [ProviderController::class, 'subcategoriesForCreateWizard'])->name('create.subcategories-for-zone');
        Route::post('check-owner-contact-unique', [ProviderController::class, 'checkOwnerContactUnique'])->name('check-owner-contact-unique');
        Route::get('zone-from-location', [ProviderController::class, 'zoneFromLocation'])->name('zone-from-location');
        Route::post('store', [ProviderController::class, 'store'])->name('store');
        Route::get('edit/{id}', [ProviderController::class, 'edit'])->name('edit');
        Route::put('update/{id}', [ProviderController::class, 'update'])->name('update');
        Route::post('details/{id}/other-phone', [ProviderController::class, 'storeOtherPhone'])->name('other-phone.store');
        Route::post('details/{id}/other-phone/remove', [ProviderController::class, 'destroyOtherPhone'])->name('other-phone.destroy');
        Route::delete('delete/{id}', [ProviderController::class, 'destroy'])->name('delete');
        Route::any('details/{id}', [ProviderController::class, 'details'])->name('details');
        Route::post('details/{id}/questionnaire', [ProviderController::class, 'updateQuestionnaire'])->name('details.questionnaire.update');
        Route::post('details/{id}/expertise', [ProviderController::class, 'updateExpertise'])->name('details.expertise.update');
        Route::post('details/{id}/add-payment', [ProviderController::class, 'addPaymentToProvider'])->name('details.add_payment');
        Route::get('details/{id}/payment-balance-entries', [ProviderController::class, 'paymentBalanceEntries'])->name('details.payment_balance_entries');
        Route::post('details/{id}/collect-amount', [ProviderController::class, 'collectAmountFromProvider'])->name('details.collect_amount');
        Route::post('details/{id}/revert-settlement-payment', [ProviderController::class, 'revertProviderSettlementPayment'])->name('details.revert_settlement_payment');
        Route::post('details/{id}/whatsapp/provider-payment-reminder/preview', [ProviderController::class, 'whatsappProviderPaymentReminderPreview'])->name('details.whatsapp.provider_payment_reminder.preview');
        Route::post('details/{id}/whatsapp/provider-payment-reminder/send', [ProviderController::class, 'whatsappProviderPaymentReminderSend'])->name('details.whatsapp.provider_payment_reminder.send');
        Route::get('export', [ProviderController::class, 'export'])->name('export');
        Route::post('export', [ProviderController::class, 'exportDownload'])->name('export.download');
        Route::any('download', [ProviderController::class, 'download'])->name('download');
        Route::any('reviews/download', [ProviderController::class, 'reviewsDownload'])->name('reviews.download');
        Route::get('get-provider-info/{provider_id}', [ProviderController::class, 'getProviderInfo'])->name('get-provider-info');

        Route::group(['prefix' => 'subscription-package', 'as' => 'subscription-package.'], function () {
            Route::post('to-commission', [SubscriptionController::class, 'toCommission'])->name('to.commission');
            Route::post('renew-payment', [SubscriptionController::class, 'renewPayment'])->name('renew.payment');
            Route::post('renew-ajax', [SubscriptionController::class, 'ajaxRenewPackage'])->name('renew.ajax');
            Route::post('shift-payment', [SubscriptionController::class, 'shiftPayment'])->name('shift.payment');
            Route::post('shift-ajax', [SubscriptionController::class, 'ajaxShiftPackage'])->name('shift.ajax');
            Route::post('purchase-payment', [SubscriptionController::class, 'purchasePayment'])->name('purchase.payment');
            Route::post('purchase-ajax', [SubscriptionController::class, 'ajaxPurchasePackage'])->name('purchase.ajax');
            Route::post('cancel', [SubscriptionController::class, 'cancel'])->name('cancel');
        });

        Route::group(['prefix' => 'account', 'as' => 'account.'], function () {
            Route::post('update/{id}', [ProviderController::class, 'updateAccountInfo'])->name('update');
            Route::get('delete/{id}', [ProviderController::class, 'deleteAccountInfo'])->name('delete');
        });

        Route::group(['prefix' => 'sub-category', 'as' => 'sub_category.'], function () {
            Route::get('update-subscription/{id}', [ProviderController::class, 'updateSubscription'])->name('update_subscription');
        });

        Route::any('onboarding-request', [ProviderController::class, 'onboardingRequest'])->name('onboarding_request');
        Route::get('onboarding-request/export', [ProviderController::class, 'onboardingExport'])->name('onboarding.export');
        Route::post('onboarding-request/export', [ProviderController::class, 'onboardingExportDownload'])->name('onboarding.export.download');
        Route::get('onboarding-details/{id}', [ProviderController::class, 'onboardingDetails'])->name('onboarding_details');
        Route::get('update-approval/{id}/{status}', [ProviderController::class, 'updateApproval'])->name('update-approval');

        Route::any('showcase-approval', [ProviderController::class, 'showcaseApprovalRequest'])->name('showcase_approval');
        Route::get('showcase-approval/update/{id}/{status}', [ProviderController::class, 'updateShowcaseApproval'])->name('showcase_approval_update');

        Route::any('profile-change-request', [ProviderController::class, 'profileChangeRequest'])->name('profile_change_request');
        Route::get('profile-change-details/{id}', [ProviderController::class, 'profileChangeDetails'])->name('profile_change_details');
        Route::get('profile-change/update/{id}/{status}', [ProviderController::class, 'updateProfileChangeApproval'])->name('profile_change_update');
        Route::post('profile-change/review/{id}', [ProviderController::class, 'reviewProfileChange'])->name('profile_change_review');
        Route::post('profile-change/review-field/{id}', [ProviderController::class, 'reviewProfileChangeField'])->name('profile_change_review_field');

        Route::group(['prefix' => 'collect-cash', 'as' => 'collect_cash.'], function () {
            Route::get('/{id}', [CollectCashController::class, 'index'])->name('list');
            Route::post('/', [CollectCashController::class, 'collectCash'])->name('store');
        });
    });
});


Route::group(['prefix' => 'provider', 'as' => 'provider.', 'namespace' => 'Web\Provider', 'middleware' => ['provider']], function () {
    Route::get('setup-guide/status', [ProviderProviderController::class, 'refreshSetupGuideUI'])->name('setup-guide.status');

    Route::post('search-routing', [ProviderProviderController::class, 'searchRouting'])->name('search.routing');
    Route::get('lang/{locale}', [LanguageController::class, 'lang'])->name('lang');
    Route::get('get-updated-data', [ProviderProviderController::class, 'getUpdatedData'])->name('get_updated_data');
    Route::get('dashboard', [ProviderProviderController::class, 'dashboard'])->name('dashboard');
    Route::post('/set-modal-closed', [ProviderProviderController::class, 'setModalClosed'])->name('set.modal.closed');
    Route::get('update-dashboard-earning-graph', [ProviderProviderController::class, 'updateDashboardEarningGraph'])->name('update-dashboard-earning-graph');
    Route::post('subscribeToTopic', [ProviderProviderController::class, 'subscribeToTopic'])->name('subscribeToTopic');
    Route::post('store/search-routing', [ProviderProviderController::class, 'storeClickedRoute'])->name('search.routing.store');
    Route::get('recent-search', [ProviderProviderController::class, 'recentSearch'])->name('recent.search');

    Route::get('bank-info', [ProviderProviderController::class, 'bankInfo'])->name('bank_info');
    Route::put('update-bank-info', [ProviderProviderController::class, 'updateBankInfo'])->name('update_bank_info');

    Route::any('account-info', [ProviderProviderController::class, 'accountInfo'])->name('account_info');
    Route::any('adjust', [ProviderProviderController::class, 'adjust'])->name('adjust');
    Route::any('reviews/download', [ProviderProviderController::class, 'reviewsDownload'])->name('reviews.download');

    //profile
    Route::get('profile-update', [ProviderProviderController::class, 'profileInfo'])->name('profile_update');
    Route::post('profile-update', [ProviderProviderController::class, 'updateProfile']);

    Route::delete('delete', [ProviderProviderController::class, 'deleteProvider'])->name('delete_account');

    Route::group(['prefix' => 'chat', 'as' => 'chat.'], function () {
        Route::get('conversation', [ProviderProviderController::class, 'conversation'])->name('conversation');
    });

    Route::group(['prefix' => 'sub-category', 'as' => 'sub_category.'], function () {
        Route::get('subscribed', [ProviderProviderController::class, 'subscribedSubCategories'])->name('subscribed');
        Route::get('status-update/{id}', [ProviderProviderController::class, 'statusUpdate'])->name('status-update');
        Route::get('available/services', [ProviderProviderController::class, 'availableServices'])->name('available-services');
        Route::get('download', [ProviderProviderController::class, 'download'])->name('download');
    });

    Route::group(['prefix' => 'withdraw', 'as' => 'withdraw.'], function () {
        Route::any('/', [WithdrawController::class, 'index'])->name('list');
        Route::post('/store', [WithdrawController::class, 'withdraw'])->name('store');
        Route::any('download', [WithdrawController::class, 'download'])->name('download');
    });

    Route::group(['prefix' => 'report', 'as' => 'report.', 'namespace' => 'Report', 'middleware' => 'subscription:reports_&_analytics'], function () {
        //Transaction Report
        Route::any('transaction', [TransactionReportController::class, 'getTransactionReport'])->name('transaction');
        Route::any('transaction/download', [TransactionReportController::class, 'downloadTransactionReport'])->name('transaction.download');

        //Booking Report
        Route::any('booking', [BookingReportController::class, 'getBookingReport'])->name('booking');
        Route::any('booking/download', [BookingReportController::class, 'getBookingReportDownload'])->name('booking.download');

        //Business Report
        Route::group(['prefix' => 'business', 'as' => 'business.'], function () {
            Route::any('overview', [OverviewReportController::class, 'getBusinessOverviewReport'])->name('overview');
            Route::any('overview/download', [OverviewReportController::class, 'getBusinessOverviewReportDownload'])->name('overview.download');
            Route::any('earning', [EarningReportController::class, 'getBusinessEarningReport'])->name('earning');
            Route::any('earning/download', [EarningReportController::class, 'getBusinessEarningReportDownload'])->name('earning.download');
            Route::any('expense', [ExpenseReportController::class, 'getBusinessExpenseReport'])->name('expense');
            Route::any('expense/download', [ExpenseReportController::class, 'getBusinessExpenseReportDownload'])->name('expense.download');
        });
    });
});
