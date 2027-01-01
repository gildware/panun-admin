<?php

use Illuminate\Support\Facades\Route;
use Modules\BookingModule\Http\Controllers\Web\Admin\BookingCommentController;
use Modules\BookingModule\Http\Controllers\Web\Admin\DeletedBookingController;
use Modules\BookingModule\Http\Controllers\Web\Admin\BookingConfigurationController;
use Modules\BookingModule\Http\Controllers\Web\Admin\BookingController;
use Modules\BookingModule\Http\Controllers\Web\Admin\AppCustomRequestController;
use Modules\BookingModule\Http\Controllers\Web\Admin\WebBookingController;
use Modules\BookingModule\Http\Controllers\Web\Admin\WebProviderRequestController;
use Modules\ReviewModule\Http\Controllers\Web\Admin\BookingReviewController;
use Modules\WhatsAppModule\Http\Controllers\Web\Admin\BookingWhatsAppAdminPromptController;
use Modules\BookingModule\Http\Controllers\Web\Provider\BookingController as ProviderBookingController;


Route::group(['prefix' => 'admin', 'as' => 'admin.', 'namespace' => 'Web\Admin', 'middleware' => ['admin']], function () {
    Route::group(['prefix' => 'booking', 'as' => 'booking.'], function () {
        Route::get('deleted', [DeletedBookingController::class, 'index'])->middleware(['can:booking_view'])->name('deleted');
        Route::post('deleted/{id}/restore', [DeletedBookingController::class, 'restore'])->middleware(['can:booking_delete'])->name('deleted.restore');
        Route::delete('deleted/{id}', [DeletedBookingController::class, 'forceDestroy'])->middleware(['can:booking_delete'])->name('deleted.force');
        Route::any('repeat/list', [BookingController::class, 'repeatList'])->name('repeat_list');
        Route::match(['get', 'post'], 'create/repeat', [BookingController::class, 'createRepeat'])->name('create-repeat');
        Route::match(['get', 'post'], 'create', [BookingController::class, 'create'])->name('create');
        Route::get('create/from-lead/{lead}', [BookingController::class, 'createFromLead'])->name('create-from-lead');
        Route::get('create/from-whatsapp-booking/{booking_id}', [BookingController::class, 'createFromWhatsAppBooking'])->name('create-from-whatsapp-booking');
        Route::get('web-bookings', [WebBookingController::class, 'index'])->middleware(['can:booking_view'])->name('web-bookings.index');
        Route::get('web-bookings/{id}', [WebBookingController::class, 'show'])->middleware(['can:booking_view'])->name('web-bookings.show');
        Route::delete('web-bookings/{id}', [WebBookingController::class, 'destroy'])->middleware(['can:booking_delete'])->name('web-bookings.destroy');
        Route::post('web-bookings/{id}/delete', [WebBookingController::class, 'destroy'])->middleware(['can:booking_delete'])->name('web-bookings.delete');
        Route::get('web-provider-requests', [WebProviderRequestController::class, 'index'])->middleware(['can:booking_view'])->name('web-provider-requests.index');
        Route::get('web-provider-requests/{id}', [WebProviderRequestController::class, 'show'])->middleware(['can:booking_view'])->name('web-provider-requests.show');
        Route::delete('web-provider-requests/{id}', [WebProviderRequestController::class, 'destroy'])->middleware(['can:booking_delete'])->name('web-provider-requests.destroy');
        Route::get('app-custom-requests', [AppCustomRequestController::class, 'index'])->middleware(['can:booking_view'])->name('app-custom-requests.index');
        Route::get('app-custom-requests/{id}', [AppCustomRequestController::class, 'show'])->middleware(['can:booking_view'])->name('app-custom-requests.show');
        Route::post('app-custom-requests/{id}/update', [AppCustomRequestController::class, 'update'])->middleware(['can:booking_view'])->name('app-custom-requests.update');
        Route::delete('app-custom-requests/{id}', [AppCustomRequestController::class, 'destroy'])->middleware(['can:booking_delete'])->name('app-custom-requests.destroy');
        Route::post('preview', [BookingController::class, 'preview'])->name('preview');
        Route::post('convert-to-repeat/{id}', [BookingController::class, 'convertToRepeat'])->name('convert_to_repeat');
        Route::post('stop-repeat/{id}', [BookingController::class, 'stopRepeat'])->name('stop_repeat');
        Route::post('extend-repeat/{id}', [BookingController::class, 'extendRepeat'])->name('extend_repeat');
        Route::post('repeat-visit/{repeatId}/services', [BookingController::class, 'updateRepeatVisitServices'])->name('repeat_visit_services');
        Route::post('repeat-visiting-charge/{id}', [BookingController::class, 'updateRepeatVisitingCharge'])->name('repeat_visiting_charge');
        Route::post('repeat-visit/{repeatId}/visiting-charge', [BookingController::class, 'updateRepeatVisitVisitingCharge'])->name('repeat_visit_visiting_charge');
        Route::post('repeat-series-dates/{id}', [BookingController::class, 'updateRepeatSeriesDates'])->name('repeat_series_dates');
        Route::post('store', [BookingController::class, 'store'])->name('store');
        Route::post('whatsapp-automation-prompt/send', [BookingWhatsAppAdminPromptController::class, 'send'])->name('whatsapp_automation_prompt.send');
        Route::post('whatsapp-automation-prompt/send-row', [BookingWhatsAppAdminPromptController::class, 'sendRow'])->name('whatsapp_automation_prompt.send_row');
        Route::post('whatsapp-automation-prompt/skip-row', [BookingWhatsAppAdminPromptController::class, 'skipRow'])->name('whatsapp_automation_prompt.skip_row');
        Route::get('success/{id}', [BookingController::class, 'success'])->name('success');
        Route::any('list/special-scenarios', [BookingController::class, 'specialScenarioBookings'])->name('list.special_scenarios');
        Route::any('list/cancelled-by-provider', [BookingController::class, 'cancelledByProviderList'])->name('list.cancelled_by_provider');
        Route::any('list/cancelled-by-customer', [BookingController::class, 'cancelledByCustomerList'])->name('list.cancelled_by_customer');
        Route::any('reviews/list', [BookingReviewController::class, 'index'])->name('reviews.list');
        Route::any('list', [BookingController::class, 'index'])->name('list');
        Route::any('list/verification', [BookingController::class, 'bookingVerificationList'])->name('list.verification');
        Route::any('list/verification/download', [BookingController::class, 'downloadBookingVerificationList'])->name('list.verification.download');
        Route::any('list/offline-payment', [BookingController::class, 'bookingOfflinePaymentList'])->name('offline.payment');
        Route::get('check', [BookingController::class, 'checkBooking'])->name('check');
        Route::any('details/{id}', [BookingController::class, 'details'])->name('details');
        Route::post('{id}/ai-review', [\Modules\LeadManagement\Http\Controllers\Web\Admin\RecordAiReviewController::class, 'booking'])->middleware(['can:booking_view', 'throttle:6,1'])->name('ai-review');
        Route::post('{booking}/comments', [BookingCommentController::class, 'store'])->middleware(['can:booking_view'])->name('comments.store');
        Route::put('comments/{comment}/pin', [BookingCommentController::class, 'togglePin'])->middleware(['can:booking_view'])->name('comments.pin');
        Route::delete('comments/{comment}', [BookingCommentController::class, 'destroy'])->middleware(['can:booking_view'])->name('comments.destroy');
        Route::get('todays-followups', [BookingController::class, 'todaysFollowups'])->name('todays_followups');
        Route::post('followup/{id}', [BookingController::class, 'storeFollowup'])->name('followup.store');
        Route::match(['put', 'post'], 'followup/{id}/{followupId}', [BookingController::class, 'updateFollowup'])->name('followup.update');
        Route::put('followup/{id}/{followupId}/details', [BookingController::class, 'editFollowup'])->middleware(['can:booking_view'])->name('followup.edit');
        Route::delete('followup/{id}/{followupId}', [BookingController::class, 'destroyFollowup'])->middleware(['can:booking_view'])->name('followup.destroy');
        Route::get('call-logs/whatsapp-templates', [BookingController::class, 'callLogWhatsAppTemplates'])->middleware(['can:booking_view'])->name('call-logs.whatsapp-templates');
        Route::post('{booking}/call-logs/whatsapp-draft', [BookingController::class, 'callLogWhatsAppDraft'])->middleware(['can:booking_view'])->name('call-logs.whatsapp-draft');
        Route::post('{booking}/call-logs', [BookingController::class, 'storeCallLog'])->middleware(['can:booking_view'])->name('call-logs.store');
        Route::put('{booking}/call-logs/{followup}', [BookingController::class, 'updateCallLog'])->middleware(['can:booking_view'])->name('call-logs.update');
        Route::delete('{booking}/call-logs/{followup}', [BookingController::class, 'destroyCallLog'])->middleware(['can:booking_view'])->name('call-logs.destroy');
        Route::post('followup/{id}/{followupId}/transcribe', [BookingController::class, 'transcribeFollowupRecording'])->middleware(['can:booking_view'])->name('followup.transcribe');
        Route::get('followup/{followup}/recording', [\Modules\LeadManagement\Http\Controllers\Web\Admin\StoredRecordingController::class, 'bookingFollowup'])->name('followup.recording');
        Route::post('{id}/customer-non-responsive', [BookingController::class, 'markCustomerNonResponsive'])->middleware(['can:booking_view'])->name('customer_non_responsive.mark');
        Route::post('{id}/customer-non-responsive/reopen', [BookingController::class, 'reopenCustomerNonResponsive'])->middleware(['can:booking_view'])->name('customer_non_responsive.reopen');
        Route::get('repeat-details/{id}', [BookingController::class, 'repeatDetails'])->name('repeat_details');
        Route::get('repeat-single-details/{id}', [BookingController::class, 'repeatSingleDetails'])->name('repeat_single_details');
        Route::match(['get', 'post'], 'status-update/{id}', [BookingController::class, 'statusUpdate'])->name('status_update');
        Route::post('{id}/complete-await-payment', [BookingController::class, 'markCompletedAwaitingPayment'])->name('complete_await_payment');
        Route::post('{id}/resume-from-await-payment', [BookingController::class, 'resumeFromAwaitingPayment'])->name('resume_from_await_payment');
        Route::post('financial-settlement/preview/{id}', [BookingController::class, 'financialSettlementPreview'])->name('financial_settlement.preview');
        Route::post('financial-settlement/save/{id}', [BookingController::class, 'financialSettlementSave'])->name('financial_settlement.save');
        Route::post('financial-settlement/save-and-cancel/{id}', [BookingController::class, 'financialSettlementSaveAndCancel'])->name('financial_settlement.save_and_cancel');
        Route::post('financial-settlement/save-and-complete/{id}', [BookingController::class, 'financialSettlementSaveAndComplete'])->name('financial_settlement.save_and_complete');
        Route::post('financial-settlement/revert-modal-partials/{id}', [BookingController::class, 'revertFinancialSettlementModalPartialPayments'])->name('financial_settlement.revert_modal_partials');
        Route::post('up-coming-booking-cancel/{id}', [BookingController::class, 'upComingBookingCancel'])->name('up_coming_booking_cancel');
        Route::get('configuration', [BookingConfigurationController::class, 'index'])->middleware(['can:booking_configuration_view'])->name('configuration.index');
        Route::post('configuration', [BookingConfigurationController::class, 'store'])->middleware(['can:booking_configuration_add'])->name('configuration.store');
        Route::put('configuration/{id}', [BookingConfigurationController::class, 'update'])->middleware(['can:booking_configuration_update'])->name('configuration.update');
        Route::delete('configuration/{id}', [BookingConfigurationController::class, 'destroy'])->middleware(['can:booking_configuration_delete'])->name('configuration.destroy');
        Route::get('verification-status-update/{id}', [BookingController::class, 'verificationUpdate'])->name('verification_status_update');
        Route::post('verification-status/{id}', [BookingController::class, 'verificationStatus'])->name('verification-status');
        Route::post('provider-cancellation-request/{id}', [BookingController::class, 'providerCancellationRequestReview'])->name('provider_cancellation_request.review');
        Route::get('payment-update/{id}', [BookingController::class, 'paymentUpdate'])->name('payment_update');
        Route::any('schedule-update/{id}', [BookingController::class, 'scheduleUpdate'])->name('schedule_update');
        Route::any('up-coming-booking-schedule-update/{id}', [BookingController::class, 'upComingBookingScheduleUpdate'])->name('up_coming_booking_schedule_update');
        Route::put('serviceman-update/{id}', [BookingController::class, 'servicemanUpdate'])->name('serviceman_update');
        Route::put('info-update/{id}', [BookingController::class, 'updateBookingInfo'])->name('info-update');
        Route::put('admin-commission-override/{id}', [BookingController::class, 'updateAdminCommissionOverride'])->name('admin_commission_override.update');
        Route::post('extra-service/{id}', [BookingController::class, 'storeExtraService'])->name('extra-service.store');
        Route::put('extra-service/{id}/{extraId}', [BookingController::class, 'updateExtraService'])->name('extra-service.update');
        Route::put('additional-charges/{id}', [BookingController::class, 'updateBookingAdditionalCharges'])->name('additional-charges.update');
        Route::delete('extra-service/{id}/{extraId}', [BookingController::class, 'destroyExtraService'])->name('extra-service.destroy');
        Route::post('service-address-update/{id}', [BookingController::class, 'serviceAddressUpdate'])->name('service_address_update');
        Route::get('export', [BookingController::class, 'export'])->name('export');
        Route::any('download', [BookingController::class, 'download'])->name('download');
        Route::any('invoice/{id}', [BookingController::class, 'invoice'])->name('invoice');
        Route::any('single-repeat-invoice/{id}', [BookingController::class, 'fullBookingSingleInvoice'])->name('single_invoice');
        Route::any('full-repeat-invoice/{id}', [BookingController::class, 'fullBookingInvoice'])->name('full_repeat_invoice');
        Route::any('customer-fullbooking-single-invoice/{id}/{lang}', [BookingController::class, 'customerFullBookingSingleInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('customer-fullbooking-single-invoice');
        Route::any('customer-fullbooking-invoice/{id}/{lang}', [BookingController::class, 'customerFullBookingInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('customer-fullbooking-invoice');
        Route::any('provider-fullbooking-single-invoice/{id}/{lang}', [BookingController::class, 'providerFullBookingSingleInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('provider-fullbooking-single-invoice');
        Route::any('provider-fullbooking-invoice/{id}/{lang}', [BookingController::class, 'providerFullBookingInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('provider-fullbooking-invoice');
        Route::any('serviceman-fullbooking-single-invoice/{id}/{lang}', [BookingController::class, 'servicemanFullBookingSingleInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('serviceman-fullbooking-single-invoice');
        Route::any('customer-invoice/{id}/{lang}', [BookingController::class, 'customerInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('customer-invoice');
        Route::any('provider-invoice/{id}/{lang}', [BookingController::class, 'providerInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('provider-invoice');
        Route::any('serviceman-invoice/{id}/{lang}', [BookingController::class, 'servicemanInvoice'])->withoutMiddleware('admin')->middleware('signed')->name('serviceman-invoice');

        Route::any('switch-payment-method/{id}', [BookingController::class, 'switchPaymentMethod'])->name('switch-payment-method');
        Route::any('offline-payment/verify', [BookingController::class, 'verifyOfflinePayment'])->name('offline-payment.verify');
        Route::post('add-payment/{id}', [BookingController::class, 'addPayment'])->name('add-payment');
        Route::post('partial-payment/delete/{id}', [BookingController::class, 'deleteAdminPartialPayment'])->name('partial_payment.delete');
        Route::post('loss-writeoff/{id}', [BookingController::class, 'writeOffScaledLoss'])->name('loss_writeoff');
        Route::post('loss-writeoff/{id}/revert', [BookingController::class, 'revertWriteOffScaledLoss'])->name('loss_writeoff.revert');
        Route::post('refund/{id}', [BookingController::class, 'refund'])->name('refund');
        Route::post('refund-to-wallet/{id}', [BookingController::class, 'refundToWallet'])->name('refund_to_wallet');
        Route::post('refund-to-wallet/{id}/revert', [BookingController::class, 'revertWalletRefund'])->name('refund_to_wallet.revert');
        Route::post('refund/{id}/revert', [BookingController::class, 'revertTransferRefund'])->name('refund.revert');
        Route::post('compensation/{id}', [BookingController::class, 'addCompensation'])->name('compensation');
        Route::post('reopen/{id}', [BookingController::class, 'reopenFromCompleted'])->name('reopen');
        Route::post('reopen-resolve/{id}', [BookingController::class, 'resolveReopenTicket'])->name('reopen-resolve');
        Route::post('reopen-resolve-complete/{id}', [BookingController::class, 'resolveReopenAndComplete'])->name('reopen-resolve-complete');
        Route::post('reopen-scenario/allow-completion/{id}', [BookingController::class, 'reopenScenarioAllowCompletion'])->name('reopen_scenario.allow_completion');
        Route::post('reopen-scenario/disputed-refund/{id}', [BookingController::class, 'reopenScenarioDisputedRefund'])->name('reopen_scenario.disputed_refund');

        Route::delete('delete/{id}', [BookingController::class, 'destroy'])->name('delete');

        Route::group(['prefix' => 'service', 'as' => 'service.'], function () {
            Route::put('update-booking-service', [BookingController::class, 'updateBookingService'])->name('update_booking_service');
            Route::put('update-repeat-booking-service', [BookingController::class, 'updateRepeatBookingService'])->name('update_repeat_booking_service');
            Route::get('ajax-get-service-info', [BookingController::class, 'ajaxGetServiceInfo'])->name('ajax-get-service-info');
            Route::get('ajax-get-variation', [BookingController::class, 'ajaxGetVariant'])->name('ajax-get-variant');
            Route::get('ajax-get-billing-summary', [BookingController::class, 'ajaxGetBillingSummary'])->name('ajax-get-billing-summary');
            Route::post('ajax-create-booking-cart-summary', [BookingController::class, 'ajaxCreateBookingCartSummary'])->name('ajax-create-booking-cart-summary');
            Route::get('ajax-get-categories', [BookingController::class, 'ajaxGetCategories'])->name('ajax-get-categories');
            Route::get('ajax-get-subcategories', [BookingController::class, 'ajaxGetSubcategories'])->name('ajax-get-subcategories');
            Route::get('ajax-get-services', [BookingController::class, 'ajaxGetServices'])->name('ajax-get-services');
            Route::get('ajax-get-providers', [BookingController::class, 'ajaxGetProviders'])->name('ajax-get-providers');
            Route::get('ajax-search-customers', [BookingController::class, 'ajaxSearchCustomers'])->name('ajax-search-customers');
        });

        Route::get('rebooking/details/{id}', [BookingController::class, 'reBookingDetails'])->name('rebooking.details');
        Route::get('rebooking/ongoing/{id}', [BookingController::class, 'reBookingOngoing'])->name('rebooking.ongoing');

        Route::post('change-service-location/{id}', [BookingController::class, 'changeServiceLocation'])->name('change-service-location');
        Route::post('repeat-change-service-location/{id}', [BookingController::class, 'repeatChangeServiceLocation'])->name('repeat.change-service-location');
    });
});

Route::group(['prefix' => 'provider', 'as' => 'provider.', 'namespace' => 'Web\Provider', 'middleware' => ['provider']], function () {

    Route::group(['prefix' => 'booking', 'as' => 'booking.'], function () {
        Route::any('list', [ProviderBookingController::class, 'index'])->name('list');
        Route::get('check', [ProviderBookingController::class, 'checkBooking'])->name('check');
        Route::get('details/{id}', [ProviderBookingController::class, 'details'])->name('details');
        Route::get('repeat-details/{id}', [ProviderBookingController::class, 'repeatDetails'])->name('repeat_details');
        Route::get('repeat-single-details/{id}', [ProviderBookingController::class, 'repeatSingleDetails'])->name('repeat_single_details');
        Route::get('request-accept/{booking_id}', [ProviderBookingController::class, 'requestAccept'])->name('accept');
        Route::get('request-ignore/{booking_id}', [ProviderBookingController::class, 'requestIgnore'])->name('ignore');
        Route::any('status-update/{id}', [ProviderBookingController::class, 'statusUpdate'])->name('status_update');
        Route::any('payment-update/{id}', [ProviderBookingController::class, 'paymentUpdate'])->name('payment_update');
        Route::any('schedule-update/{id}', [ProviderBookingController::class, 'scheduleUpdate'])->name('schedule_update');
        Route::put('serviceman-update/{id}', [ProviderBookingController::class, 'servicemanUpdate'])->name('serviceman_update');
        Route::put('service-address-update/{id}', [BookingController::class, 'serviceAddressUpdate'])->name('service_address_update');
        Route::get('up-coming-booking-cancel/{id}', [ProviderBookingController::class, 'upComingBookingCancel'])->name('up_coming_booking_cancel');
        Route::any('up-coming-booking-schedule-update/{id}', [ProviderBookingController::class, 'upComingBookingScheduleUpdate'])->name('up_coming_booking_schedule_update');
        Route::any('download', [ProviderBookingController::class, 'download'])->name('download');
        Route::any('invoice/{id}', [ProviderBookingController::class, 'invoice'])->name('invoice');
        Route::any('single-repeat-invoice/{id}', [ProviderBookingController::class, 'fullBookingSingleInvoice'])->name('single_invoice');
        Route::any('full-repeat-invoice/{id}', [ProviderBookingController::class, 'fullBookingInvoice'])->name('full_repeat_invoice');
        Route::post('evidence-photos-upload/{id}', [ProviderBookingController::class, 'evidencePhotosUpload'])->name('evidence_photos_upload');
        Route::get('otp/resend', [ProviderBookingController::class, 'resendOtp'])->name('otp.resend');

        Route::group(['prefix' => 'service', 'as' => 'service.'], function () {
            Route::put('update-booking-service', [ProviderBookingController::class, 'updateBookingService'])->name('update_booking_service');
            Route::put('update-repeat-booking-service', [ProviderBookingController::class, 'updateRepeatBookingService'])->name('update_repeat_booking_service');
            Route::get('ajax-get-service-info', [ProviderBookingController::class, 'ajaxGetServiceInfo'])->name('ajax-get-service-info');
            Route::get('ajax-get-variation', [ProviderBookingController::class, 'ajaxGetVariant'])->name('ajax-get-variant');
        });

        Route::post('change-service-location/{id}', [ProviderBookingController::class, 'changeServiceLocation'])->name('change-service-location');
        Route::post('repeat-change-service-location/{id}', [ProviderBookingController::class, 'repeatChangeServiceLocation'])->name('repeat.change-service-location');
        Route::get('calendar-view', [ProviderBookingController::class, 'calendarView'])->name('calendar.view');
        Route::get('calendar-events', [ProviderBookingController::class, 'calendarEvents'])->name('calendar.events');
        Route::get('calendar-events/bookings', [ProviderBookingController::class, 'getCalendarBookingList'])->name('calendar.events.bookings');
    });
});
