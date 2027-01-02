<?php

use Illuminate\Support\Facades\Route;
use Modules\AdminModule\Http\Controllers\Web\Admin\AccountsPayrollController;
use Modules\AdminModule\Http\Controllers\Web\Admin\AdminController;
use Modules\AdminModule\Http\Controllers\Web\Admin\EmployeeProgressReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\RoleController;
use Modules\AdminModule\Http\Controllers\Web\Admin\EmployeeController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Analytics\SearchController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\BookingReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\CategoryReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\GeographicReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\DailyEmployeeReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\Business\EarningReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\Business\ExpenseReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\Business\OverviewReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\ProviderReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\Report\TransactionReportController;
use Modules\AdminModule\Http\Controllers\Web\Admin\DataTransferController;
use Modules\AdminModule\Http\Controllers\Web\Admin\SystemMaintenanceController;
use Modules\AdminModule\Http\Controllers\Web\Admin\SystemLogsController;
use Modules\AdminModule\Http\Controllers\Web\Admin\AdminBusinessAiController;
use Modules\AdminModule\Http\Controllers\Web\Admin\AiManagerController;
use Modules\AdminModule\Http\Controllers\Web\Admin\AiManagerSettingsController;
use Modules\AdminModule\Http\Controllers\Web\Admin\AdminAiTextImproviseController;
use Modules\AdminModule\Http\Controllers\Web\Admin\AdminAssistantController;
use Modules\AdminModule\Http\Controllers\Web\Admin\AdminPinnedNavController;
use Modules\AdminModule\Http\Controllers\Web\Admin\NotificationController;
use Modules\AdminModule\Http\Controllers\Web\Admin\StaffPresenceController;
use Modules\AdminModule\Http\Controllers\Web\Admin\ProcessGuideController;
use Modules\AdminModule\Http\Controllers\Web\Admin\OpenWorkController;
use Modules\AdminModule\Http\Controllers\Web\Admin\WorkflowStepController;
use Modules\AdminModule\Http\Controllers\Web\Admin\ImpersonationController;
use Modules\AdminModule\Http\Controllers\Web\Admin\MarketingHubController;
use Modules\AdminModule\Http\Controllers\Web\Admin\ReportsHubController;
use Modules\AdminModule\Http\Controllers\Web\Admin\PeopleHrController;
use Modules\AdminModule\Http\Controllers\Web\Admin\PeopleWorkspaceController;
use Modules\AdminModule\Http\Controllers\Web\Admin\SettingsHubController;
use Modules\AdminModule\Http\Controllers\Web\Admin\WorkspaceController;
use Modules\AdminModule\Http\Controllers\Web\Admin\TrainingCallController;
use Modules\AdminModule\Http\Controllers\Web\Admin\TrainingController;
use Modules\AdminModule\Http\Controllers\Web\Admin\TrainingCurriculumController;
use Modules\AdminModule\Http\Controllers\Web\Admin\TrainingManageController;
use Modules\AdminModule\Http\Controllers\Web\Admin\WorkspaceDashboardController;


Route::group(['prefix' => 'admin', 'as' => 'admin.', 'namespace' => 'Web\Admin', 'middleware' => ['admin']], function () {
    Route::get('component', [AdminController::class, 'component'])->name('component');

    Route::get('setup-guide/status', [AdminController::class, 'refreshSetupGuideUI'])->name('setup-guide.status');
    Route::post('setup-guide/welcome-ack', [AdminController::class, 'acknowledgeSetupGuideWelcome'])->name('setup-guide.welcome-ack');

    Route::post('search-routing', [AdminController::class, 'searchRouting'])->name('search.routing');
    Route::get('dashboard/finance', [AdminController::class, 'financeDashboard'])->name('dashboard.finance');
    Route::get('accounts/attendance', function () {
        return redirect()->route('admin.hr.attendance', request()->query());
    })->name('accounts.attendance');
    Route::get('accounts/salary', [PeopleHrController::class, 'index'])->name('accounts.salary');
    Route::get('accounts/payroll', [AccountsPayrollController::class, 'index'])->name('accounts.payroll');
    Route::get('dashboard/people', [WorkspaceDashboardController::class, 'people'])->name('dashboard.people');
    Route::get('dashboard/hr', [WorkspaceDashboardController::class, 'hr'])->name('dashboard.hr');
    Route::get('dashboard/training', [WorkspaceDashboardController::class, 'training'])->name('dashboard.training');
    Route::get('dashboard/operations', [AdminController::class, 'operationsDashboard'])->name('dashboard.operations');
    Route::get('dashboard/score', [AdminController::class, 'scoreDashboard'])->name('dashboard.score');
    Route::get('dashboard/operating-system', [AdminController::class, 'operatingSystem'])->name('dashboard.operating-system');
    Route::get('dashboard/business-system', [AdminController::class, 'businessSystem'])->name('dashboard.business-system');
    Route::get('dashboard/rank-marks-chart', [AdminController::class, 'rankMarksChart'])->name('dashboard.rank-marks-chart');
    Route::get('dashboard/progress-scope', [AdminController::class, 'progressScope'])->name('dashboard.progress-scope');
    Route::get('dashboard/phone-lookup', [AdminController::class, 'quickPhoneLookup'])->name('dashboard.phone-lookup');
    Route::get('dashboard/phone-suggest', [AdminController::class, 'quickPhoneSuggest'])->name('dashboard.phone-suggest');
    Route::get('workspace', [WorkspaceController::class, 'choose'])->name('workspace.choose');
    Route::get('workspace/{workspace}', [WorkspaceController::class, 'enter'])->name('workspace.enter');
    Route::get('dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('followup-lock/pending', [\Modules\AdminModule\Http\Controllers\Web\Admin\FollowupLockController::class, 'pending'])->name('followup-lock.pending');
    Route::get('followup-lock/modal', [\Modules\AdminModule\Http\Controllers\Web\Admin\FollowupLockController::class, 'modal'])->name('followup-lock.modal');
    Route::post('followup-lock/snooze', [\Modules\AdminModule\Http\Controllers\Web\Admin\FollowupLockController::class, 'snooze'])->name('followup-lock.snooze');
    Route::post('followup-lock/resume', [\Modules\AdminModule\Http\Controllers\Web\Admin\FollowupLockController::class, 'resume'])->name('followup-lock.resume');
    Route::post('followup-lock/call-log', [\Modules\AdminModule\Http\Controllers\Web\Admin\FollowupLockController::class, 'storeCallLog'])->name('followup-lock.call-log');
    Route::get('callback-lock/pending', [\Modules\AdminModule\Http\Controllers\Web\Admin\CallbackLockController::class, 'pending'])->name('callback-lock.pending');
    Route::get('callback-lock/modal', [\Modules\AdminModule\Http\Controllers\Web\Admin\CallbackLockController::class, 'modal'])->name('callback-lock.modal');
    Route::post('callback-lock/snooze', [\Modules\AdminModule\Http\Controllers\Web\Admin\CallbackLockController::class, 'snooze'])->name('callback-lock.snooze');
    Route::post('callback-lock/resume', [\Modules\AdminModule\Http\Controllers\Web\Admin\CallbackLockController::class, 'resume'])->name('callback-lock.resume');
    Route::get('settings/home-cache', [SettingsHubController::class, 'homeCache'])->name('settings.home-cache');
    Route::get('settings/timesheet', [SettingsHubController::class, 'timesheet'])->name('settings.timesheet');
    Route::post('settings/timesheet', [SettingsHubController::class, 'saveTimesheet'])->name('settings.timesheet.save');
    Route::get('settings/{section?}', [SettingsHubController::class, 'index'])->name('settings.index');
    Route::get('marketing/{section?}', [MarketingHubController::class, 'index'])->name('marketing.index');
    Route::get('reports/{section?}', [ReportsHubController::class, 'index'])->name('reports.index');
    Route::get('my-progress', [EmployeeProgressReportController::class, 'index'])->name('my-progress');
    Route::get('my-progress/ranking/employee', [EmployeeProgressReportController::class, 'employeeRankingReport'])->name('my-progress.ranking-employee');
    Route::get('my-progress/ranking', [EmployeeProgressReportController::class, 'rankingReport'])->name('my-progress.ranking');
    Route::get('my-progress/rank-metric', [EmployeeProgressReportController::class, 'rankMetricDetail'])->name('my-progress.rank-metric');

    Route::get('open-work', [OpenWorkController::class, 'index'])->name('open-work.index');

    Route::post('ai/improvise-text', [AdminAiTextImproviseController::class, 'improvise'])
        ->middleware(['throttle:30,1'])
        ->name('ai.improvise-text');

    Route::get('ai-manager/my-issues', [AiManagerController::class, 'myIssues'])->name('ai-manager.my-issues');
    Route::get('ai-manager/dashboard', [AiManagerController::class, 'dashboard'])->name('ai-manager.dashboard');
    Route::get('ai-manager/settings', [AiManagerSettingsController::class, 'edit'])->name('ai-manager.settings');
    Route::post('ai-manager/settings', [AiManagerSettingsController::class, 'save'])->name('ai-manager.settings.save');
    Route::post('ai-manager/settings/reset', [AiManagerSettingsController::class, 'reset'])->name('ai-manager.settings.reset');
    Route::post('ai-manager/settings/dry-run', [AiManagerSettingsController::class, 'dryRun'])->name('ai-manager.settings.dry-run');
    Route::post('ai-manager/settings/rebuild-catalog', [AiManagerSettingsController::class, 'rebuildCatalog'])->name('ai-manager.settings.rebuild');
    Route::get('ai-manager/digests', [AiManagerController::class, 'digests'])->name('ai-manager.digests');
    Route::get('ai-manager/digests/{digest}', [AiManagerController::class, 'showDigest'])->name('ai-manager.digests.show');
    Route::get('ai-manager/daily-report', [AiManagerController::class, 'dailyReport'])->name('ai-manager.daily-report');
    Route::get('ai-manager/daily-report/{digest}', [AiManagerController::class, 'showDailyReport'])->name('ai-manager.daily-report.show');
    Route::post('ai-manager/run', [AiManagerController::class, 'run'])->name('ai-manager.run');
    Route::get('ai-manager/record-findings', [AiManagerController::class, 'recordFindings'])->name('ai-manager.record-findings');
    Route::post('ai-manager/findings/{finding}/snooze', [AiManagerController::class, 'snooze'])->name('ai-manager.findings.snooze');
    Route::post('ai-manager/findings/{finding}/dismiss', [AiManagerController::class, 'dismiss'])->name('ai-manager.findings.dismiss');
    Route::post('ai-manager/findings/{finding}/recheck', [AiManagerController::class, 'recheck'])
        ->middleware(['throttle:20,1'])
        ->name('ai-manager.findings.recheck');

    Route::middleware(['can:ai_assistant_view'])->prefix('assistant')->as('assistant.')->group(function () {
        Route::get('messages', [AdminAssistantController::class, 'messages'])->name('messages');
        Route::post('chat', [AdminAssistantController::class, 'chat'])->name('chat');
        Route::post('reset', [AdminAssistantController::class, 'reset'])->name('reset');
        Route::get('findings', [AdminAssistantController::class, 'findings'])->name('findings');
        Route::get('find', [AdminAssistantController::class, 'find'])->name('find');
        Route::get('context', [AdminAssistantController::class, 'context'])->name('context');
    });

    Route::get('workflow/stuck', [WorkflowStepController::class, 'stuckIndex'])->middleware(['can:lead_view'])->name('workflow.stuck');
    Route::post('workflow/steps/toggle', [WorkflowStepController::class, 'toggle'])->name('workflow.steps.toggle');
    Route::post('workflow/steps/confirm-bulk', [WorkflowStepController::class, 'confirmBulk'])->name('workflow.steps.confirm-bulk');
    Route::post('workflow/check-gate', [WorkflowStepController::class, 'checkGate'])->name('workflow.check-gate');

    Route::get('training', [TrainingController::class, 'index'])->name('training.index');
    Route::get('training/manage', [TrainingManageController::class, 'index'])->name('training.manage');
    Route::post('training/manage', [TrainingManageController::class, 'store'])->name('training.manage.store');
    Route::get('training/manage/{program}/edit', [TrainingManageController::class, 'edit'])->name('training.manage.edit');
    Route::put('training/manage/{program}', [TrainingManageController::class, 'update'])->name('training.manage.update');
    Route::get('training/manage/{program}/curriculum', [TrainingCurriculumController::class, 'show'])->name('training.manage.curriculum');
    Route::post('training/manage/{program}/sections', [TrainingCurriculumController::class, 'storeSection'])->name('training.manage.sections.store');
    Route::put('training/manage/{program}/sections/{section}', [TrainingCurriculumController::class, 'updateSection'])->name('training.manage.sections.update');
    Route::post('training/manage/{program}/sections/reorder', [TrainingCurriculumController::class, 'reorderSections'])->name('training.manage.sections.reorder');
    Route::post('training/manage/{program}/sections/{section}/move/{direction}', [TrainingCurriculumController::class, 'moveSection'])->whereIn('direction', ['up', 'down'])->name('training.manage.sections.move');
    Route::post('training/manage/{program}/sections/{section}/lessons/reorder', [TrainingCurriculumController::class, 'reorderLessons'])->name('training.manage.lessons.reorder');
    Route::delete('training/manage/{program}/sections/{section}', [TrainingCurriculumController::class, 'destroySection'])->name('training.manage.sections.destroy');
    Route::post('training/manage/{program}/sections/{section}/lessons', [TrainingCurriculumController::class, 'storeLesson'])->name('training.manage.lessons.store');
    Route::put('training/manage/{program}/lessons/{lesson}', [TrainingCurriculumController::class, 'updateLesson'])->name('training.manage.lessons.update');
    Route::delete('training/manage/{program}/lessons/{lesson}', [TrainingCurriculumController::class, 'destroyLesson'])->name('training.manage.lessons.destroy');
    Route::post('training/manage/{program}/lessons/{lesson}/move/{direction}', [TrainingCurriculumController::class, 'moveLesson'])->whereIn('direction', ['up', 'down'])->name('training.manage.lessons.move');
    Route::post('training/manage/{program}/lessons/{lesson}/generate-questions', [TrainingCurriculumController::class, 'generateQuestions'])->name('training.manage.lessons.generate');
    Route::get('training/media/{lesson}', [TrainingController::class, 'media'])->name('training.media');
    Route::post('training/{assignment}/lessons/{lesson}/seen', [TrainingController::class, 'markContentSeen'])->name('training.lesson.seen');
    Route::post('training/{assignment}/lessons/{lesson}/done', [TrainingController::class, 'completeLesson'])->name('training.lesson.done');
    Route::post('training/{assignment}/lessons/{lesson}/quiz', [TrainingController::class, 'submitLessonQuiz'])->name('training.lesson.quiz');
    Route::post('training/{assignment}/lessons/{lesson}/ai', [TrainingController::class, 'submitLessonAi'])->name('training.lesson.ai');
    Route::post('training/manage/{program}/publish', [TrainingManageController::class, 'publish'])->name('training.manage.publish');
    Route::delete('training/manage/{program}/questions/{question}', [TrainingManageController::class, 'destroyQuestion'])->name('training.manage.questions.destroy');
    Route::delete('training/manage/{program}/points/{point}', [TrainingManageController::class, 'destroyPoint'])->name('training.manage.points.destroy');
    Route::get('training/assign', [TrainingManageController::class, 'assignForm'])->name('training.assign');
    Route::post('training/assign', [TrainingManageController::class, 'assign'])->name('training.assign.store');
    Route::get('training/live', [TrainingManageController::class, 'live'])->name('training.live');
    Route::get('training/calls', [TrainingCallController::class, 'index'])->name('training.calls.index');
    Route::get('training/calls/manage', [TrainingCallController::class, 'manage'])->name('training.calls.manage');
    Route::get('training/calls/manage/create', [TrainingCallController::class, 'create'])->name('training.calls.manage.create');
    Route::post('training/calls/manage', [TrainingCallController::class, 'store'])->name('training.calls.manage.store');
    Route::get('training/calls/manage/{test}', [TrainingCallController::class, 'edit'])->name('training.calls.manage.edit');
    Route::put('training/calls/manage/{test}', [TrainingCallController::class, 'update'])->name('training.calls.manage.update');
    Route::post('training/calls/manage/{test}/publish', [TrainingCallController::class, 'publish'])->name('training.calls.manage.publish');
    Route::get('training/calls/manage/{test}/assign', [TrainingCallController::class, 'assignForm'])->name('training.calls.manage.assign');
    Route::post('training/calls/manage/{test}/assign', [TrainingCallController::class, 'assign'])->name('training.calls.manage.assign.store');
    Route::get('training/calls/{assignment}', [TrainingCallController::class, 'show'])->name('training.calls.show');
    Route::get('training/calls/{assignment}/room', [TrainingCallController::class, 'room'])->name('training.calls.room');
    Route::post('training/calls/{assignment}/start', [TrainingCallController::class, 'start'])->name('training.calls.start');
    Route::post('training/calls/{assignment}/turn', [TrainingCallController::class, 'turn'])->name('training.calls.turn');
    Route::post('training/calls/{assignment}/voice', [TrainingCallController::class, 'voice'])->name('training.calls.voice');
    Route::post('training/calls/{assignment}/finish', [TrainingCallController::class, 'finish'])->name('training.calls.finish');
    Route::get('training/calls/{assignment}/result', [TrainingCallController::class, 'result'])->name('training.calls.result');
    Route::post('training/{assignment}/restart', [TrainingController::class, 'restart'])->name('training.restart');
    Route::get('training/{assignment}/attempts', [TrainingController::class, 'attempts'])->name('training.attempts');
    Route::get('training/{assignment}', [TrainingController::class, 'content'])->name('training.content');
    Route::post('training/{assignment}/content', [TrainingController::class, 'completeContent'])->name('training.content.done');
    Route::get('training/{assignment}/questions', [TrainingController::class, 'questions'])->name('training.questions');
    Route::post('training/{assignment}/questions', [TrainingController::class, 'submitQuestions'])->name('training.questions.submit');
    Route::get('training/{assignment}/ai', [TrainingController::class, 'ai'])->name('training.ai');
    Route::post('training/{assignment}/ai', [TrainingController::class, 'submitAi'])->name('training.ai.submit');
    Route::get('training/{assignment}/certificate', [TrainingController::class, 'certificate'])->name('training.certificate');

    Route::get('process-guides', [ProcessGuideController::class, 'index'])->name('process-guides.index');
    Route::get('process-guides/board.json', [ProcessGuideController::class, 'board'])->name('process-guides.board');
    Route::post('process-guides/board', [ProcessGuideController::class, 'saveBoard'])->name('process-guides.board.save');
    Route::post('process-guides/groups', [ProcessGuideController::class, 'saveGroups'])->name('process-guides.groups.save');

    Route::get('business-ai', [AdminBusinessAiController::class, 'index'])->name('business-ai.index');
    Route::get('business-ai/messages', [AdminBusinessAiController::class, 'messages'])->name('business-ai.messages');
    Route::post('business-ai/chat', [AdminBusinessAiController::class, 'chat'])->name('business-ai.chat');
    Route::post('business-ai/reset', [AdminBusinessAiController::class, 'reset'])->name('business-ai.reset');

    Route::get('system-logs', [SystemLogsController::class, 'index'])->name('system-logs.index');
    Route::post('system-logs/clear', [SystemLogsController::class, 'clear'])->name('system-logs.clear');

    Route::get('data-transfer', [DataTransferController::class, 'index'])->name('data-transfer.index');
    Route::get('data-transfer/export/{domain}', [DataTransferController::class, 'export'])->name('data-transfer.export');
    Route::post('data-transfer/preview', [DataTransferController::class, 'preview'])->name('data-transfer.preview');
    Route::post('data-transfer/import', [DataTransferController::class, 'import'])->name('data-transfer.import');
    Route::get('system-maintenance/data-reset', [SystemMaintenanceController::class, 'index'])->name('system-maintenance.data-reset.index');
    Route::post('system-maintenance/data-reset', [SystemMaintenanceController::class, 'reset'])->name('system-maintenance.data-reset.run');
    Route::post('system-maintenance/data-reset/progress/init', [SystemMaintenanceController::class, 'progressInit'])->name('system-maintenance.data-reset.progress.init');
    Route::post('system-maintenance/data-reset/progress/step', [SystemMaintenanceController::class, 'progressStep'])->name('system-maintenance.data-reset.progress.step');
    Route::get('update-dashboard-earning-graph', [AdminController::class, 'updateDashboardEarningGraph'])->name('update-dashboard-earning-graph');
    Route::get('profile-update', [AdminController::class, 'profileInfo'])->name('profile_update');
    Route::post('profile-update', [AdminController::class, 'updateProfile']);
    Route::get('get-updated-data', [AdminController::class, 'getUpdatedData'])->name('get_updated_data');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/{id}/detail', [NotificationController::class, 'detail'])->name('notifications.detail');
    Route::get('notifications/{id}', [NotificationController::class, 'show'])->name('notifications.show');
    Route::post('notifications/mark-all-read', [AdminController::class, 'markAllNotificationsRead'])->name('notifications.mark_all_read');
    Route::post('notifications/mark-all-read-page', [NotificationController::class, 'markAllRead'])->name('notifications.mark_all_read_page');
    Route::post('notifications/{id}/read', [AdminController::class, 'markNotificationRead'])->name('notifications.read');

    Route::group(['prefix' => 'staff-presence', 'as' => 'staff-presence.'], function () {
        Route::post('heartbeat', [StaffPresenceController::class, 'heartbeat'])->name('heartbeat');
        Route::post('status', [StaffPresenceController::class, 'updateStatus'])->name('status');
        Route::get('pending-away', [StaffPresenceController::class, 'pendingAway'])->name('pending-away');
        Route::post('away-reason', [StaffPresenceController::class, 'submitAwayReason'])->name('away-reason');
        Route::post('snooze-away', [StaffPresenceController::class, 'snoozeAway'])->name('snooze-away');
        Route::get('verify-gap-call', [StaffPresenceController::class, 'verifyGapCall'])->name('verify-gap-call');
        Route::get('search-call-targets', [StaffPresenceController::class, 'searchCallTargets'])->name('search-call-targets');
        Route::get('list', [StaffPresenceController::class, 'list'])->name('list');
        Route::get('history-dates', [StaffPresenceController::class, 'historyDates'])->name('history-dates');
        Route::get('history', [StaffPresenceController::class, 'history'])->name('history');
    });

    Route::group(['prefix' => 'staff-activity', 'as' => 'staff-activity.'], function () {
        Route::get('/', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'index'])->name('index');
        Route::get('timelines', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'boardTimelines'])->name('timelines');
        Route::get('shifts', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffShiftRosterController::class, 'index'])->name('shifts');
        Route::post('shifts/weekly', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffShiftRosterController::class, 'saveWeekly'])->name('shifts.weekly.save');
        Route::post('shifts/override', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffShiftRosterController::class, 'saveOverride'])->name('shifts.override.save');
        Route::delete('shifts/override', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffShiftRosterController::class, 'clearOverride'])->name('shifts.override.clear');
        Route::get('employee/{user}', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'timeline'])->name('timeline');
        Route::post('away/{period}/review', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'reviewAway'])->name('away.review');
        Route::get('away/{period}/proof', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'callProof'])->name('away.proof');
        Route::get('settings', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'settings'])->name('settings');
        Route::post('settings', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'saveSettings'])->name('settings.save');
        Route::post('templates', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'storeTemplate'])->name('templates.store');
        Route::put('templates/{template}', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'updateTemplate'])->name('templates.update');
        Route::delete('templates/{template}', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'deleteTemplate'])->name('templates.destroy');
        Route::post('roster', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'saveRoster'])->name('roster.save');
        Route::post('overrides', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'storeOverride'])->name('overrides.store');
        Route::delete('overrides/{override}', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'deleteOverride'])->name('overrides.destroy');
        Route::post('audit-calls', [\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class, 'runCallAudit'])->name('audit-calls');
    });

    Route::post('pinned-nav', [AdminPinnedNavController::class, 'save'])->name('pinned-nav.save');
    Route::post('store/search-routing', [AdminController::class, 'storeClickedRoute'])->name('search.routing.store');
    Route::get('recent-search', [AdminController::class, 'recentSearch'])->name('recent.search');

    Route::group(['prefix' => 'role', 'as' => 'role.'], function () {
        Route::any('list', [RoleController::class, 'index'])->name('index');
        Route::any('create', [RoleController::class, 'create'])->name('create');
        Route::post('store', [RoleController::class, 'store'])->name('store');
        Route::get('edit/{id}', [RoleController::class, 'edit'])->name('edit');
        Route::put('update/{id}', [RoleController::class, 'update'])->name('update');
        Route::any('status-update/{id}', [RoleController::class, 'statusUpdate'])->name('status-update');
        Route::delete('delete/{id}', [RoleController::class, 'destroy'])->name('delete');
        Route::any('download', [RoleController::class, 'download'])->name('download');
    });

    Route::post('impersonate/leave', [ImpersonationController::class, 'leave'])->name('impersonate.leave');
    Route::get('employee/{id}/impersonate', [ImpersonationController::class, 'start'])->name('employee.impersonate');

    Route::group(['prefix' => 'people', 'as' => 'people.'], function () {
        Route::get('/', [PeopleWorkspaceController::class, 'index'])->name('index');
        Route::post('details', [PeopleWorkspaceController::class, 'updateDetails'])->name('details');
        Route::post('documents', [PeopleWorkspaceController::class, 'storeDocument'])->name('documents.store');
        Route::get('documents/{document}/view', [PeopleWorkspaceController::class, 'viewDocument'])->name('documents.view');
        Route::get('documents/{document}/download', [PeopleWorkspaceController::class, 'downloadDocument'])->name('documents.download');
        Route::post('leave', [PeopleWorkspaceController::class, 'storeLeave'])->name('leave.store');
        Route::post('leave/{leaveRequest}/cancel', [PeopleWorkspaceController::class, 'cancelLeave'])->name('leave.cancel');
        Route::post('timesheet', [PeopleWorkspaceController::class, 'storeTimesheet'])->name('timesheet.store');
        Route::post('timesheet/day', [PeopleWorkspaceController::class, 'storeTimesheetDay'])->name('timesheet.day');
        Route::get('payslips/{payslip}/download', [PeopleWorkspaceController::class, 'downloadPayslip'])->name('payslips.download');

        Route::get('team', [PeopleWorkspaceController::class, 'team'])->name('team');
        Route::get('approvals', [PeopleWorkspaceController::class, 'approvals'])->name('approvals');
        Route::post('team/leave/{leaveRequest}', [PeopleWorkspaceController::class, 'decideLeave'])->name('team.leave.decide');
        Route::post('team/timesheets/{timesheet}', [PeopleWorkspaceController::class, 'decideTimesheet'])->name('team.timesheet.decide');

        Route::get('records', [PeopleWorkspaceController::class, 'records'])->name('records');
        Route::post('records/profile', [PeopleWorkspaceController::class, 'updateProfile'])->name('records.profile');
        Route::post('records/allowances', [PeopleWorkspaceController::class, 'updateAllowances'])->name('records.allowances');
        Route::get('holidays', [PeopleWorkspaceController::class, 'holidays'])->name('holidays');
        Route::post('holidays', [PeopleWorkspaceController::class, 'storeHoliday'])->name('holidays.store');
        Route::put('holidays/{holiday}', [PeopleWorkspaceController::class, 'updateHoliday'])->name('holidays.update');
        Route::delete('holidays/{holiday}', [PeopleWorkspaceController::class, 'destroyHoliday'])->name('holidays.destroy');
        Route::post('records/documents/{document}/verify', [PeopleWorkspaceController::class, 'verifyDocument'])->name('records.documents.verify');
        Route::post('records/payslips', [PeopleWorkspaceController::class, 'storePayslip'])->name('records.payslips.store');
        Route::post('records/payslips/publish', [PeopleWorkspaceController::class, 'publishPayslips'])->name('records.payslips.publish');
    });

    Route::group(['prefix' => 'hr', 'as' => 'hr.'], function () {
        Route::post('person', [PeopleHrController::class, 'updatePerson'])->name('person');
        Route::post('departments', [PeopleHrController::class, 'storeDepartment'])->name('departments.store');
        Route::post('departments/{department}', [PeopleHrController::class, 'updateDepartment'])->name('departments.update');
        Route::delete('departments/{department}', [PeopleHrController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::post('documents', [PeopleHrController::class, 'storePersonDocument'])->name('documents.store');
        Route::delete('documents/{document}', [PeopleHrController::class, 'destroyPersonDocument'])->name('documents.destroy');
        Route::post('documents/ask', [PeopleHrController::class, 'askDocument'])->name('documents.ask');
        Route::post('documents/{document}/reject', [PeopleHrController::class, 'rejectDocument'])->name('documents.reject');
        Route::post('leave/{leaveRequest}/cancel', [PeopleHrController::class, 'cancelLeave'])->name('leave.cancel');
        Route::post('leave/types', [PeopleHrController::class, 'storeLeaveType'])->name('leave.types.store');
        Route::post('leave/types/{leaveType}', [PeopleHrController::class, 'updateLeaveType'])->name('leave.types.update');
        Route::delete('leave/types/{leaveType}', [PeopleHrController::class, 'destroyLeaveType'])->name('leave.types.destroy');
        Route::post('leave/policies', [PeopleHrController::class, 'storeLeavePolicy'])->name('leave.policies.store');
        Route::post('leave/policies/{policy}', [PeopleHrController::class, 'updateLeavePolicy'])->name('leave.policies.update');
        Route::delete('leave/policies/{policy}', [PeopleHrController::class, 'destroyLeavePolicy'])->name('leave.policies.destroy');
        Route::post('leave/assign', [PeopleHrController::class, 'assignLeavePolicy'])->name('leave.assign');
        Route::delete('leave/policies/{policy}/departments/{department}', [PeopleHrController::class, 'detachLeaveDepartment'])->name('leave.departments.detach');
        Route::delete('leave/policies/{policy}/stages/{stage}', [PeopleHrController::class, 'detachLeaveStage'])->name('leave.stages.detach');
        Route::delete('leave/assignments/{assignment}', [PeopleHrController::class, 'unassignLeavePolicy'])->name('leave.assignments.destroy');
        Route::post('leave/grant', [PeopleHrController::class, 'grantLeave'])->name('leave.grant');
        Route::post('salary', [PeopleHrController::class, 'saveSalary'])->name('salary');
        Route::post('adjustment', [PeopleHrController::class, 'saveAdjustment'])->name('adjustment');
        Route::get('attendance', [PeopleHrController::class, 'index'])->name('attendance');
        Route::post('attendance/lock', [PeopleHrController::class, 'lockAttendance'])->name('attendance.lock');
        Route::post('attendance/unlock', [PeopleHrController::class, 'unlockAttendance'])->name('attendance.unlock');
        Route::post('attendance/marks', [PeopleHrController::class, 'saveAttendanceMarks'])->name('attendance.marks');
        Route::post('payroll/build', [PeopleHrController::class, 'buildPayroll'])->name('payroll.build');
        Route::post('payroll/{payslip}/hold', [PeopleHrController::class, 'holdPayslip'])->name('payroll.hold');
        Route::post('payroll/{payslip}/bonus', [PeopleHrController::class, 'addBonus'])->name('payroll.bonus');
        Route::post('payroll/bonus/{adjustment}/remove', [PeopleHrController::class, 'removeBonus'])->name('payroll.bonus.remove');
        Route::post('payroll/publish', [PeopleHrController::class, 'publishPayroll'])->name('payroll.publish');
        Route::post('payroll/lock', [PeopleHrController::class, 'lockPayroll'])->name('payroll.lock');
        Route::get('payroll/net', [PeopleHrController::class, 'netPayFile'])->name('payroll.net');
        Route::post('configuration', [PeopleHrController::class, 'saveTimesheetConfiguration'])->name('configuration');
        Route::post('configuration/tasks', [PeopleHrController::class, 'storeTimesheetTask'])->name('configuration.tasks.store');
        Route::post('configuration/tasks/{timesheetTask}', [PeopleHrController::class, 'updateTimesheetTask'])->name('configuration.tasks.update');
        Route::delete('configuration/tasks/{timesheetTask}', [PeopleHrController::class, 'destroyTimesheetTask'])->name('configuration.tasks.destroy');
        Route::get('{section?}', [PeopleHrController::class, 'index'])
            ->where('section', 'people|person|departments|leave|configuration|attendance|payroll|salary|home')
            ->name('index');
    });

    Route::group(['prefix' => 'employee', 'as' => 'employee.'], function () {
        Route::any('list', [EmployeeController::class, 'index'])->name('index');
        Route::any('create', [EmployeeController::class, 'create'])->name('create');
        Route::post('store', [EmployeeController::class, 'store'])->name('store');
        Route::get('profile/{id}', [EmployeeController::class, 'profile'])->name('profile');
        Route::put('profile/{id}', [EmployeeController::class, 'updateProfile'])->name('profile.update');
        Route::get('edit/{id}', [EmployeeController::class, 'edit'])->name('edit');
        Route::get('set-permission/{id}', [EmployeeController::class, 'setPermission'])->name('set.permission');
        Route::put('update/{id}', [EmployeeController::class, 'update'])->name('update');
        Route::any('status-update/{id}', [EmployeeController::class, 'statusUpdate'])->name('status-update');
        Route::delete('delete/{id}', [EmployeeController::class, 'destroy'])->name('delete');
        Route::any('download', [EmployeeController::class, 'download'])->name('download');
        Route::get('ajax-role-access', [EmployeeController::class, 'ajaxRoleAccess'])->name('ajax.role.access');
        Route::get('ajax-employee-role-access', [EmployeeController::class, 'ajaxEmployeeRoleAccess'])->name('ajax.employee.role.access');
    });
});

Route::group(['prefix' => 'admin', 'as' => 'admin.', 'namespace' => 'Web\Admin', 'middleware' => ['admin']], function () {

    Route::group(['prefix' => 'report', 'as' => 'report.', 'namespace' => 'Report'], function () {
        Route::any('transaction', [TransactionReportController::class, 'getTransactionReport'])->name('transaction');
        Route::any('transaction/download', [TransactionReportController::class, 'downloadTransactionReport'])->name('transaction.download');

        Route::get('daily-employee', [DailyEmployeeReportController::class, 'index'])->name('daily-employee');
        Route::get('daily-employee/detail', [DailyEmployeeReportController::class, 'detail'])->name('daily-employee.detail');

        Route::any('booking', [BookingReportController::class, 'getBookingReport'])->name('booking');
        Route::any('booking/download', [BookingReportController::class, 'getBookingReportDownload'])->name('booking.download');
        Route::post('booking/drilldown', [BookingReportController::class, 'getBookingReportDrilldown'])->name('booking.drilldown');

        Route::get('geographic', [GeographicReportController::class, 'index'])->name('geographic');
        Route::get('category', [CategoryReportController::class, 'index'])->name('category');

        Route::any('provider', [ProviderReportController::class, 'getProviderReport'])->name('provider');
        Route::any('provider/download', [ProviderReportController::class, 'getProviderReportDownload'])->name('provider.download');

        Route::group(['prefix' => 'business', 'as' => 'business.'], function () {
            Route::any('overview', [OverviewReportController::class, 'getBusinessOverviewReport'])->name('overview');
            Route::any('overview/download', [OverviewReportController::class, 'getBusinessOverviewReportDownload'])->name('overview.download');
            Route::any('earning', [EarningReportController::class, 'getBusinessEarningReport'])->name('earning');
            Route::any('subscription-earning', [EarningReportController::class, 'getBusinessSubscriptionEarningReport'])->name('subscription-earning');
            Route::any('commission-earning', [EarningReportController::class, 'getBusinessCommissionEarningReport'])->name('commission-earning');
            Route::any('earning/download', [EarningReportController::class, 'getBusinessEarningReportDownload'])->name('earning.download');
            Route::any('expense', [ExpenseReportController::class, 'getBusinessExpenseReport'])->name('expense');
            Route::any('expense/download', [ExpenseReportController::class, 'getBusinessExpenseReportDownload'])->name('expense.download');
            Route::any('subscription-earning/download', [EarningReportController::class, 'subEarningDownload'])->name('subscription.download');
            Route::any('commission-earning/download', [EarningReportController::class, 'comEarningDownload'])->name('commission.download');
        });
    });

    Route::group(['prefix' => 'analytics', 'as' => 'analytics.', 'namespace' => 'Analytics'], function () {
        Route::group(['prefix' => 'search', 'as' => 'search.'], function () {
            Route::any('keyword', [SearchController::class, 'getKeywordSearchAnalytics'])->name('keyword');
            Route::any('customer', [SearchController::class, 'getCustomerSearchAnalytics'])->name('customer');
        });
    });

});


