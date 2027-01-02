<?php

use Illuminate\Support\Facades\Route;
use Modules\LeadManagement\Http\Controllers\Web\Admin\AdSourceController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\DeletedCallController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\DeletedLeadController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadCommentController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadConfigurationController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadHuntingBoardController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadOtherPhoneLinkController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadFollowupController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadOutboundEnquiryController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadReportController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\OmniDimensionVoiceCallController;
use Modules\LeadManagement\Http\Controllers\SuperfoneWebhookController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\SourceController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\StoredRecordingController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\SuperfoneApiLogController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\SuperfoneCallController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\VoiceCallCronJobController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\WhatsAppVoiceFollowupController;

Route::post('/webhooks/superfone/calls', [SuperfoneWebhookController::class, 'calls'])
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])
    ->name('webhooks.superfone.calls');

Route::group([
    'prefix' => 'admin',
    'as' => 'admin.',
    'middleware' => ['admin'],
], function () {
    Route::group(['prefix' => 'lead', 'as' => 'lead.'], function () {
        Route::get('/', [LeadController::class, 'index'])->middleware(['can:lead_view'])->name('index');
        Route::get('export', [LeadController::class, 'export'])->middleware(['can:lead_export'])->name('export');
        Route::post('export', [LeadController::class, 'exportDownload'])->middleware(['can:lead_export'])->name('export.download');
        Route::get('deleted', [DeletedLeadController::class, 'index'])->middleware(['can:lead_view'])->name('deleted');
        Route::post('deleted/{id}/restore', [DeletedLeadController::class, 'restore'])->middleware(['can:lead_delete'])->name('deleted.restore');
        Route::delete('deleted/{id}', [DeletedLeadController::class, 'forceDestroy'])->middleware(['can:lead_delete'])->name('deleted.force');
        Route::get('hunting-board', [LeadHuntingBoardController::class, 'index'])->middleware(['can:lead_view'])->name('hunting-board.index');
        Route::post('hunting-board/{id}/remind', [LeadHuntingBoardController::class, 'remind'])->middleware(['can:lead_update'])->name('hunting-board.remind');
        Route::post('{id}/hunting/start', [LeadHuntingBoardController::class, 'start'])->middleware(['can:lead_update'])->name('hunting.start');
        Route::post('{id}/hunting/unpublish', [LeadHuntingBoardController::class, 'unpublish'])->middleware(['can:lead_update'])->name('hunting.unpublish');
        Route::get('create', [LeadController::class, 'create'])->middleware(['can:lead_add'])->name('create');
        Route::get('create/from-whatsapp-provider/{lead_id}', [LeadController::class, 'createFromWhatsAppProvider'])->middleware(['can:lead_add'])->name('create-from-whatsapp-provider');
        Route::get('create/from-whatsapp-booking/{booking_id}', [LeadController::class, 'createFromWhatsAppBooking'])->middleware(['can:lead_add'])->name('create-from-whatsapp-booking');
        Route::get('create/from-phone/{id}', [LeadController::class, 'createForPhone'])->middleware(['can:lead_add'])->name('create-for-phone');
        Route::post('store', [LeadController::class, 'store'])->middleware(['can:lead_add'])->name('store');
        Route::get('open-by-phone', [LeadController::class, 'openLeadsByPhone'])->middleware(['can:lead_add'])->name('open-by-phone');

        Route::group(['prefix' => 'outbound-enquiry', 'as' => 'outbound-enquiry.', 'middleware' => ['can:lead_outbound_enquiry_view']], function () {
            Route::get('/', [LeadOutboundEnquiryController::class, 'index'])->name('index');
            Route::get('create', [LeadOutboundEnquiryController::class, 'create'])->middleware(['can:lead_outbound_enquiry_add'])->name('create');
            Route::get('search-leads', [LeadOutboundEnquiryController::class, 'searchLeads'])->name('search-leads');
            Route::get('search-bookings', [LeadOutboundEnquiryController::class, 'searchBookings'])->name('search-bookings');
            Route::post('store', [LeadOutboundEnquiryController::class, 'store'])->middleware(['can:lead_outbound_enquiry_add'])->name('store');
            Route::get('{enquiry}/edit', [LeadOutboundEnquiryController::class, 'edit'])->name('edit');
            Route::put('{enquiry}', [LeadOutboundEnquiryController::class, 'update'])->name('update');
            Route::post('{enquiry}/transcribe', [LeadOutboundEnquiryController::class, 'transcribeRecording'])->name('transcribe');
            Route::get('{enquiry}/recording', [StoredRecordingController::class, 'outboundEnquiry'])->name('recording');
        });

        // Reports routes should come before parameterized {id} routes
        Route::get('reports/user', [LeadReportController::class, 'userReport'])->middleware(['can:lead_report_view'])->name('reports.user');
        Route::get('reports/inbound', [LeadReportController::class, 'inbound'])->middleware(['can:lead_report_view'])->name('reports.inbound');
        Route::get('reports/inbound/export', [LeadReportController::class, 'export'])->middleware(['can:lead_report_export'])->name('reports.inbound.export');
        Route::post('reports/inbound/export', [LeadReportController::class, 'exportDownload'])->middleware(['can:lead_report_export'])->name('reports.inbound.export.download');
        Route::get('reports/outbound', [LeadReportController::class, 'outbound'])->middleware(['can:lead_report_view'])->name('reports.outbound');
        Route::get('reports', [LeadReportController::class, 'index'])->middleware(['can:lead_report_view'])->name('reports.index');
        Route::post('reports/drilldown', [LeadReportController::class, 'getLeadReportDrilldown'])->middleware(['can:lead_report_view'])->name('reports.drilldown');
        Route::get('reports/download', [LeadReportController::class, 'download'])->middleware(['can:lead_report_export'])->name('reports.download');

        Route::group(['prefix' => 'progress', 'as' => 'progress.'], function () {
            $pc = \Modules\LeadManagement\Http\Controllers\Web\Admin\LeadProgressController::class;
            Route::get('/', [$pc, 'board'])->middleware(['can:lead_view'])->name('board');
            Route::get('reviews', [$pc, 'reviews'])->middleware(['can:lead_view'])->name('reviews');
            Route::post('reviews/{review}', [$pc, 'resolveReview'])->middleware(['can:lead_view'])->name('reviews.resolve');
            Route::get('report', [$pc, 'report'])->middleware(['can:lead_report_view'])->name('report');
            Route::get('proof/{proof}', [$pc, 'showProof'])->middleware(['can:lead_view'])->name('proof.show');
            Route::post('{lead}/waiver', [$pc, 'decideWaiver'])->middleware(['can:lead_view'])->name('waiver');
            Route::group(['prefix' => '{lead}', 'middleware' => ['can:lead_update']], function () use ($pc) {
                Route::post('next-step', [$pc, 'nextStep'])->name('next-step');
                Route::post('details', [$pc, 'details'])->name('details');
                Route::post('attempts', [$pc, 'storeAttempt'])->name('attempts.store');
                Route::post('attempts/{attempt}', [$pc, 'updateAttempt'])->name('attempts.update');
                Route::delete('attempts/{attempt}', [$pc, 'destroyAttempt'])->name('attempts.destroy');
                Route::post('advance', [$pc, 'advance'])->name('advance');
                Route::get('confirmation-link', [$pc, 'confirmationLink'])->middleware('throttle:30,1')->name('confirmation-link');
                Route::post('proof', [$pc, 'storeProof'])->name('proof.store');
                Route::post('ai', [$pc, 'refreshAi'])->middleware('throttle:6,1')->name('ai');
            });
        });

        // Today's pending follow-ups
        Route::get('todays-followups', [LeadFollowupController::class, 'todaysFollowups'])->name('todays_followups');
        Route::get('search-providers', [LeadController::class, 'searchProvidersForLead'])->middleware(['can:lead_view'])->name('search-providers');
        Route::get('search-leads-for-link', [LeadController::class, 'searchLeadsForLink'])->middleware(['can:lead_view'])->name('search-leads-for-link');
        Route::get('search-bookings-for-link', [LeadController::class, 'searchBookingsForLink'])->middleware(['can:lead_view'])->name('search-bookings-for-link');

        Route::post('{lead}/ai-review', [\Modules\LeadManagement\Http\Controllers\Web\Admin\RecordAiReviewController::class, 'lead'])->middleware(['can:lead_update', 'throttle:6,1'])->name('ai-review');
        Route::post('{lead}/comments', [LeadCommentController::class, 'store'])->middleware(['can:lead_update'])->name('comments.store');
        Route::put('comments/{comment}/pin', [LeadCommentController::class, 'togglePin'])->middleware(['can:lead_update'])->name('comments.pin');
        Route::delete('comments/{comment}', [LeadCommentController::class, 'destroy'])->middleware(['can:lead_update'])->name('comments.destroy');

        Route::post('{id}/type', [LeadController::class, 'updateType'])->middleware(['can:lead_update'])->name('type.update');
        Route::post('{id}/non-responsive', [LeadController::class, 'markNonResponsive'])->middleware(['can:lead_update'])->name('non-responsive.mark');
        Route::post('{id}/non-responsive/reopen', [LeadController::class, 'reopenNonResponsive'])->middleware(['can:lead_update'])->name('non-responsive.reopen');
        Route::post('{lead}/followups', [LeadController::class, 'storeFollowup'])->middleware(['can:lead_update'])->name('followups.store');
        Route::put('{lead}/followups/{followup}/details', [LeadController::class, 'editFollowup'])->middleware(['can:lead_update'])->name('followups.edit');
        Route::delete('{lead}/followups/{followup}', [LeadController::class, 'destroyFollowup'])->middleware(['can:lead_update'])->name('followups.destroy');
        Route::get('call-logs/whatsapp-templates', [LeadController::class, 'callLogWhatsAppTemplates'])->middleware(['can:lead_update'])->name('call-logs.whatsapp-templates');
        Route::post('{lead}/call-logs/whatsapp-draft', [LeadController::class, 'callLogWhatsAppDraft'])->middleware(['can:lead_update'])->name('call-logs.whatsapp-draft');
        Route::post('{lead}/call-logs', [LeadController::class, 'storeCallLog'])->middleware(['can:lead_update'])->name('call-logs.store');
        Route::put('{lead}/call-logs/{followup}', [LeadController::class, 'updateCallLog'])->middleware(['can:lead_update'])->name('call-logs.update');
        Route::delete('{lead}/call-logs/{followup}', [LeadController::class, 'destroyCallLog'])->middleware(['can:lead_update'])->name('call-logs.destroy');
        Route::post('{lead}/followups/{followup}/transcribe', [LeadController::class, 'transcribeFollowupRecording'])->middleware(['can:lead_update'])->name('followups.transcribe');
        Route::get('followups/{followup}/recording', [StoredRecordingController::class, 'leadFollowup'])->middleware(['can:lead_view'])->name('followups.recording');
        Route::get('{lead}/initial-call-recording', [StoredRecordingController::class, 'initialCall'])->middleware(['can:lead_view'])->name('initial-call-recording.play');
        Route::post('{lead}/initial-call-recording/transcribe', [LeadController::class, 'transcribeInitialCallRecording'])->middleware(['can:lead_update'])->name('initial-call-recording.transcribe');
        Route::put('{id}', [LeadController::class, 'update'])->middleware(['can:lead_update'])->name('update');
        Route::delete('{id}', [LeadController::class, 'destroy'])->middleware(['can:lead_delete'])->name('destroy');

        Route::get('other-phone/search-people', [LeadOtherPhoneLinkController::class, 'searchPeople'])
            ->middleware(['can:lead_update'])
            ->name('other-phone.search-people');
        Route::get('other-phone/check', [LeadOtherPhoneLinkController::class, 'checkPhone'])
            ->middleware(['can:lead_update'])
            ->name('other-phone.check');
        Route::get('{id}/other-phone/options', [LeadOtherPhoneLinkController::class, 'options'])
            ->middleware(['can:lead_update'])
            ->name('other-phone.options');
        Route::post('{id}/other-phone', [LeadOtherPhoneLinkController::class, 'store'])
            ->middleware(['can:lead_update'])
            ->name('other-phone.store');
        Route::post('{id}/other-phone/finish-merge', [LeadOtherPhoneLinkController::class, 'finishMerge'])
            ->middleware(['can:lead_update'])
            ->name('other-phone.finish-merge');
        Route::post('{id}/other-phone/unlink', [LeadOtherPhoneLinkController::class, 'unlink'])
            ->middleware(['can:lead_update'])
            ->name('other-phone.unlink');

        Route::get('configuration', [LeadConfigurationController::class, 'index'])->middleware(['can:lead_configuration_view'])->name('configuration.index');
        Route::post('configuration/call-wrapup-snooze', [LeadConfigurationController::class, 'updateCallWrapupSnooze'])->middleware(['can:lead_configuration_update'])->name('configuration.call-wrapup-snooze');
        Route::post('configuration', [LeadConfigurationController::class, 'store'])->middleware(['can:lead_configuration_add'])->name('configuration.store');
        Route::put('configuration/{id}', [LeadConfigurationController::class, 'update'])->middleware(['can:lead_configuration_update'])->name('configuration.update');
        Route::delete('configuration/{id}', [LeadConfigurationController::class, 'destroy'])->middleware(['can:lead_configuration_delete'])->name('configuration.destroy');

        Route::put('{id}/checklist', [LeadController::class, 'updateProviderChecklistBulk'])->middleware(['can:lead_update'])->name('checklist.update.bulk');
        Route::put('{id}/checklist/{checklistItem}', [LeadController::class, 'updateProviderChecklist'])->middleware(['can:lead_update'])->name('checklist.update');
        Route::put('{id}/provider-status', [LeadController::class, 'updateProviderStatus'])->middleware(['can:lead_update'])->name('provider-status.update');
        Route::put('{id}/customer-status', [LeadController::class, 'updateCustomerStatus'])->middleware(['can:lead_update'])->name('customer-status.update');
        Route::put('{id}/booking-questions', [LeadController::class, 'saveBookingQuestions'])->middleware(['can:lead_update'])->name('booking-questions.update');
        Route::put('{id}/temperature', [LeadController::class, 'updateTemperature'])->middleware(['can:lead_update'])->name('temperature.update');
        Route::put('{id}/customer-tags', [LeadController::class, 'updateCustomerTags'])->middleware(['can:lead_update'])->name('customer-tags.update');
        Route::put('{id}/temporary-provider', [LeadController::class, 'updateTemporaryProvider'])->middleware(['can:lead_update'])->name('temporary-provider.update');
        Route::post('customer-tag', [LeadController::class, 'storeCustomerLeadTag'])->middleware(['can:lead_add'])->name('customer-tag.store');

        Route::post('{id}/outbound-enquiry', [LeadOutboundEnquiryController::class, 'storeFromLead'])
            ->middleware(['can:lead_outbound_enquiry_add'])
            ->name('outbound-enquiry.store-from-lead');

        Route::get('{id}', [LeadController::class, 'show'])->middleware(['can:lead_view'])->name('show');
    });

    Route::group(['prefix' => 'voice-call', 'as' => 'voice-call.', 'middleware' => ['can:lead_outbound_enquiry_view']], function () {
        Route::get('/', [OmniDimensionVoiceCallController::class, 'index'])->name('index');
        Route::get('/placed', [OmniDimensionVoiceCallController::class, 'placedCalls'])->name('placed');
        Route::post('/refresh-catalog', [OmniDimensionVoiceCallController::class, 'refreshCatalog'])->name('refresh-catalog');
        Route::get('/api-logs', [OmniDimensionVoiceCallController::class, 'apiLogs'])->name('api-logs');
        Route::get('/history', [OmniDimensionVoiceCallController::class, 'history'])->name('history');
        Route::get('/forwarded', [OmniDimensionVoiceCallController::class, 'forwardedCalls'])->name('forwarded');
        Route::get('/callback', [OmniDimensionVoiceCallController::class, 'callbackCalls'])->name('callback');
        Route::get('/bulk/campaigns', [OmniDimensionVoiceCallController::class, 'bulkCampaigns'])->name('bulk.campaigns');
        Route::get('/bulk/campaigns/{id}', [OmniDimensionVoiceCallController::class, 'bulkCampaignDetails'])->name('bulk.campaigns.show');
        Route::delete('/bulk/campaigns/{id}', [OmniDimensionVoiceCallController::class, 'cancelBulkCampaign'])
            ->middleware(['can:lead_outbound_enquiry_add'])
            ->name('bulk.campaigns.cancel');
        Route::post('/bulk/audience-preview', [OmniDimensionVoiceCallController::class, 'bulkAudiencePreview'])->name('bulk.audience-preview');
        Route::post('/bulk/audience-preview-csv', [OmniDimensionVoiceCallController::class, 'bulkAudiencePreviewCsv'])->name('bulk.audience-preview-csv');
        Route::get('/bulk/sample-csv', [OmniDimensionVoiceCallController::class, 'bulkSampleCsv'])->name('bulk.sample-csv');
        Route::delete('/history/{callLogId}', [OmniDimensionVoiceCallController::class, 'destroy'])
            ->middleware(['can:lead_outbound_enquiry_delete'])
            ->name('history.destroy');
        Route::get('/recording/{callLogId}', [OmniDimensionVoiceCallController::class, 'recording'])->name('recording');
        Route::post('/transcript/hinglish', [OmniDimensionVoiceCallController::class, 'translateTranscriptHinglish'])->name('transcript.hinglish');
        Route::post('/', [OmniDimensionVoiceCallController::class, 'store'])->middleware(['can:lead_outbound_enquiry_add'])->name('store');
        Route::post('/bulk', [OmniDimensionVoiceCallController::class, 'storeBulk'])->middleware(['can:lead_outbound_enquiry_add'])->name('bulk.store');
        Route::get('/whatsapp-followup/list', [WhatsAppVoiceFollowupController::class, 'list'])->name('whatsapp-followup.list');
        Route::get('/whatsapp-followup/conversation', [WhatsAppVoiceFollowupController::class, 'conversation'])->name('whatsapp-followup.conversation');
        Route::get('/whatsapp-followup/summary', [WhatsAppVoiceFollowupController::class, 'summary'])->name('whatsapp-followup.summary');
        Route::post('/whatsapp-followup/summary', [WhatsAppVoiceFollowupController::class, 'generateSummary'])->name('whatsapp-followup.summary.generate');
        Route::post('/whatsapp-followup/dispatch', [WhatsAppVoiceFollowupController::class, 'dispatch'])->middleware(['can:lead_outbound_enquiry_add'])->name('whatsapp-followup.dispatch');
        Route::get('/cron-jobs/runs', [VoiceCallCronJobController::class, 'runs'])->name('cron-jobs.runs');
        Route::get('/cron-jobs/runs/{run}', [VoiceCallCronJobController::class, 'runDetails'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.runs.show');
        Route::get('/cron-jobs/runs/{run}/dispatch-preview', [VoiceCallCronJobController::class, 'dispatchPreview'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.runs.dispatch-preview');
        Route::post('/cron-jobs/runs/{run}/dispatch', [VoiceCallCronJobController::class, 'approveRun'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.runs.dispatch');
        Route::post('/cron-jobs/runs/{run}/reject', [VoiceCallCronJobController::class, 'rejectRun'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.runs.reject');
        Route::post('/cron-jobs/preview-matches', [VoiceCallCronJobController::class, 'previewMatches'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.preview-matches');
        Route::post('/cron-jobs', [VoiceCallCronJobController::class, 'store'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.store');
        Route::put('/cron-jobs/{rule}', [VoiceCallCronJobController::class, 'update'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.update');
        Route::delete('/cron-jobs/{rule}', [VoiceCallCronJobController::class, 'destroy'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.destroy');
        Route::post('/cron-jobs/{rule}/stop', [VoiceCallCronJobController::class, 'stop'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.stop');
        Route::post('/cron-jobs/{rule}/start', [VoiceCallCronJobController::class, 'start'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.start');
        Route::post('/cron-jobs/{rule}/run', [VoiceCallCronJobController::class, 'runNow'])->middleware(['can:lead_outbound_enquiry_add'])->name('cron-jobs.run');
    });

    Route::group(['prefix' => 'calls', 'as' => 'calls.', 'middleware' => ['can:lead_view']], function () {
        Route::get('/', [SuperfoneCallController::class, 'index'])->name('index');
        Route::get('wrap-up', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'index'])->name('wrap-up');
        Route::get('wrap-up/pending', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'pending'])->name('wrap-up.pending');
        Route::get('wrap-up/whatsapp-templates', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'whatsappTemplates'])->name('wrap-up.whatsapp-templates');
        Route::post('wrap-up/dismiss-all', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'dismissAll'])->name('wrap-up.dismiss-all');
        Route::post('wrap-up/{call}/resume', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'resume'])->name('wrap-up.resume');
        Route::post('wrap-up/{call}/snooze', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'snooze'])->name('wrap-up.snooze');
        Route::get('wrap-up/{call}/modal', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'modal'])->name('wrap-up.modal');
        Route::get('wrap-up/{call}/followup-state', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'followupState'])->name('wrap-up.followup-state');
        Route::post('wrap-up/{call}/whatsapp-draft', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'whatsappDraft'])->name('wrap-up.whatsapp-draft');
        Route::get('wrap-up/{call}/whatsapp-recipient', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'whatsappRecipient'])->name('wrap-up.whatsapp-recipient');
        Route::post('wrap-up/{call}/pick', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'pick'])->name('wrap-up.pick');
        Route::post('wrap-up/{call}/dismiss', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'dismiss'])->name('wrap-up.dismiss');
        Route::post('wrap-up/{call}/revert', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'revert'])->name('wrap-up.revert');
        Route::get('wrap-up/{call}', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'show'])->name('wrap-up.show');
        Route::post('wrap-up/{call}', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'store'])->name('wrap-up.store');
        Route::post('wrap-up/{call}/conference', [\Modules\LeadManagement\Http\Controllers\Web\Admin\CallWrapupController::class, 'saveConference'])->middleware(['can:lead_update'])->name('wrap-up.conference');
        Route::get('export', [SuperfoneCallController::class, 'export'])->name('export');
        Route::post('export', [SuperfoneCallController::class, 'exportDownload'])->name('export.download');
        Route::get('report', [SuperfoneCallController::class, 'report'])->name('report');
        Route::get('deleted', [DeletedCallController::class, 'index'])->name('deleted');
        Route::post('deleted/{id}/restore', [DeletedCallController::class, 'restore'])->name('deleted.restore');
        Route::delete('deleted/{id}', [DeletedCallController::class, 'forceDestroy'])->name('deleted.force');
        Route::get('lead-search', [SuperfoneCallController::class, 'searchLeads'])->name('lead-search');
        Route::get('booking-search', [SuperfoneCallController::class, 'searchBookings'])->name('booking-search');
        Route::get('api-logs', [SuperfoneApiLogController::class, 'index'])->name('api-logs');
        Route::get('api-logs/{log}', [SuperfoneApiLogController::class, 'show'])->name('api-logs.show');
        Route::post('bulk-destroy', [SuperfoneCallController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('{call}/link-options', [SuperfoneCallController::class, 'linkOptions'])->name('link-options');
        Route::post('{call}/link', [SuperfoneCallController::class, 'linkLead'])->name('link');
        Route::post('{call}/booking', [SuperfoneCallController::class, 'linkBooking'])->name('booking');
        Route::post('{call}/unmatch', [SuperfoneCallController::class, 'unmatch'])->name('unmatch');
        Route::post('{call}/create-lead', [SuperfoneCallController::class, 'createLead'])->middleware(['can:lead_add'])->name('create-lead');
        Route::post('{call}/reopen-link', [SuperfoneCallController::class, 'reopenAndLink'])->middleware(['can:lead_update'])->name('reopen-link');
        Route::post('{call}/contact', [SuperfoneCallController::class, 'markContacted'])->name('contact');
        Route::get('contacts/{contact}/attachment', [SuperfoneCallController::class, 'contactAttachment'])->name('contact.attachment');
        Route::delete('{call}', [SuperfoneCallController::class, 'destroy'])->name('destroy');
        Route::get('{call}', [SuperfoneCallController::class, 'show'])->name('show');
        Route::get('{call}/recording', [SuperfoneCallController::class, 'recording'])->name('recording');
        Route::post('{call}/recording', [SuperfoneCallController::class, 'downloadRecording'])->name('recording.download');
    });
});
