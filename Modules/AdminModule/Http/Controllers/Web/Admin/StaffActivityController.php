<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\AdminModule\Entities\PeopleProfile;
use Modules\AdminModule\Entities\PeopleShiftOverride;
use Modules\AdminModule\Entities\PeopleShiftTemplate;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Services\CallPanelAuditService;
use Modules\AdminModule\Services\EmployeeDayTimelineService;
use Modules\AdminModule\Services\EmployeeShiftService;
use Modules\AdminModule\Services\PeopleWorkspace;
use Modules\AdminModule\Services\StaffCallCoverageService;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\UserManagement\Entities\User;

class StaffActivityController extends Controller
{
    public function __construct(
        private readonly StaffPresenceService $presenceService,
        private readonly EmployeeShiftService $shiftService,
        private readonly EmployeeDayTimelineService $timelineService,
        private readonly CallPanelAuditService $callAuditService,
        private readonly StaffCallCoverageService $callCoverageService,
    ) {}

    private function canManageAll(?User $user): bool
    {
        return $this->presenceService->canManageAllStaffActivity($user);
    }

    private function isSuperAdmin(?User $user): bool
    {
        return $user !== null && $user->user_type === 'super-admin';
    }

    /**
     * Live Shift Command Center + Pending Away Reviews page.
     */
    public function index(Request $request): Renderable|RedirectResponse
    {
        $actor = $request->user();
        if (! $this->canManageAll($actor)) {
            return redirect()->route('admin.staff-activity.timeline', ['user' => (string) $actor->id]);
        }

        $dateStr = (string) $request->query('date', now(EmployeeShiftService::TIMEZONE)->toDateString());
        try {
            $date = Carbon::parse($dateStr, EmployeeShiftService::TIMEZONE);
        } catch (\Throwable) {
            $date = now(EmployeeShiftService::TIMEZONE);
        }

        $board = $this->presenceService->listLiveShiftCommandCenter($date);
        $boardTracks = $this->timelineService->buildBoardTracks($date, $board['rows'] ?? []);

        $pendingReviews = Schema::hasTable('staff_presence_periods')
            ? StaffPresencePeriod::query()
                ->with('user:id,first_name,last_name,email')
                ->where('review_status', StaffPresencePeriod::REVIEW_PENDING)
                ->whereNotNull('explained_at')
                ->where('user_id', '!=', (string) $actor->id)
                ->orderByDesc('started_at')
                ->limit(60)
                ->get()
                ->filter(fn (StaffPresencePeriod $gap) => $this->presenceService->canReviewAwayPeriod($actor, $gap))
                ->take(40)
                ->values()
            : collect();

        $matchedCallsByPeriod = [];
        foreach ($pendingReviews as $gap) {
            if ($gap->reason_category === 'phone_call' && $gap->user) {
                $matchedCallsByPeriod[(string) $gap->id] = $this->callCoverageService->matchedManualCallsForPeriod($gap->user, $gap);
            }
        }

        return view('adminmodule::admin.staff-activity.index', [
            'board' => $board,
            'boardTracks' => $boardTracks,
            'selectedDate' => $date->toDateString(),
            'pendingReviews' => $pendingReviews,
            'matchedCallsByPeriod' => $matchedCallsByPeriod,
            'settings' => $this->shiftService->settings(),
        ]);
    }

    /**
     * JSON payload for the all-employee Presence + Work Engagement tracks.
     */
    public function boardTimelines(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (! $this->canManageAll($actor)) {
            abort(403);
        }

        $dateStr = (string) $request->query('date', now(EmployeeShiftService::TIMEZONE)->toDateString());
        try {
            $date = Carbon::parse($dateStr, EmployeeShiftService::TIMEZONE);
        } catch (\Throwable) {
            $date = now(EmployeeShiftService::TIMEZONE);
        }

        $board = $this->presenceService->listLiveShiftCommandCenter($date);

        return response()->json([
            'status' => 1,
            'data' => $this->timelineService->buildBoardTracks($date, $board['rows'] ?? []),
        ]);
    }

    /**
     * Employee Day Timeline (exact HTML Gantt + Call Pins + Filterable Feed).
     */
    public function timeline(Request $request, string $user): Renderable
    {
        $actor = $request->user();
        $canManageAll = $this->canManageAll($actor);

        if (! $canManageAll && (string) $actor->id !== $user) {
            abort(403);
        }

        $targetUser = User::query()->ofType(ADMIN_USER_TYPES)->findOrFail($user);
        $dateStr = (string) $request->query('date', now(EmployeeShiftService::TIMEZONE)->toDateString());
        try {
            $date = Carbon::parse($dateStr, EmployeeShiftService::TIMEZONE);
        } catch (\Throwable) {
            $date = now(EmployeeShiftService::TIMEZONE);
        }

        $timeline = $this->timelineService->build($targetUser, $date, includeManagerDiagnostics: $canManageAll);
        $isOwnTimeline = (string) $actor->id === (string) $targetUser->id
            && ! app(\Modules\AdminModule\Services\ImpersonationService::class)->isActive();
        $pendingAwayGaps = $isOwnTimeline
            ? $this->presenceService->pendingAwayGapsForUser($targetUser, $date)
            : [];

        $staffList = $canManageAll
            ? User::query()
                ->ofType(ADMIN_USER_TYPES)
                ->where('is_active', 1)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'email'])
            : collect([$targetUser]);

        return view('adminmodule::admin.staff-activity.timeline', [
            'timeline' => $timeline,
            'staffList' => $staffList,
            'canManageAll' => $canManageAll,
            'canReviewUser' => $this->presenceService->canReviewAwayForUser($actor, (string) $targetUser->id),
            'isOwnTimeline' => $isOwnTimeline,
            'pendingAwayGaps' => $pendingAwayGaps,
            'awayCategories' => StaffPresencePeriod::AWAY_REASON_CATEGORIES,
        ]);
    }

    /**
     * Manager Approve / Flag an away/offline/idle gap.
     */
    public function reviewAway(Request $request, string $period): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        if (! $this->canManageAll($actor)) {
            abort(403);
        }

        $data = $request->validate([
            'decision' => 'required|in:approved,flagged',
            'review_note' => 'nullable|string|max:255',
        ]);

        $model = StaffPresencePeriod::query()->findOrFail($period);
        if (! $this->presenceService->canReviewAwayPeriod($actor, $model)) {
            abort(403, 'You are not allowed to review this away gap.');
        }
        $updated = $this->presenceService->reviewAwayPeriod($model, $actor, $data['decision'], $data['review_note'] ?? null);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 1,
                'message' => $updated->review_status === StaffPresencePeriod::REVIEW_APPROVED ? 'Away reason approved.' : 'Away gap flagged.',
                'data' => [
                    'id' => (string) $updated->id,
                    'review_status' => $updated->review_status,
                    'review_label' => ucfirst((string) $updated->review_status),
                ],
            ]);
        }

        Toastr::success('Away review updated.');

        return back();
    }

    /**
     * Stream an uploaded optional call-proof screenshot / PDF for a presence period.
     */
    public function callProof(Request $request, string $period)
    {
        $actor = $request->user();
        $model = StaffPresencePeriod::query()->findOrFail($period);

        if (! $this->canManageAll($actor) && (string) $actor->id !== (string) $model->user_id) {
            abort(403);
        }

        abort_unless($model->hasCallProof() && Storage::disk('local')->exists((string) $model->call_proof_path), 404);

        $filename = $model->call_proof_original_name ?: basename((string) $model->call_proof_path);

        return Storage::disk('local')->response((string) $model->call_proof_path, $filename, [], 'inline');
    }

    /**
     * Settings, Shift Templates, Employee Roster & Date Overrides page.
     */
    public function settings(Request $request): Renderable
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        $settings = $this->shiftService->settings();

        return view('adminmodule::admin.staff-activity.settings', [
            'settings' => $settings,
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        $data = $request->validate([
            'idle_cutoff_minutes' => 'required|integer|min:1|max:60',
            'offline_timeout_minutes' => 'nullable|integer|min:1|max:60',
            'background_flag_minutes' => 'required|integer|min:2|max:120',
            'away_modal_min_minutes' => 'required|integer|min:1|max:120',
            'away_modal_allow_snooze' => 'nullable|boolean',
            'nudge_after_minutes' => 'required|integer|min:1|max:120',
            'escalate_after_minutes' => 'required|integer|min:2|max:240',
            'mid_shift_drop_minutes' => 'required|integer|min:3|max:120',
            'mobile_shift_alert_minutes' => 'nullable|integer|min:1|max:240',
            'call_check_before_minutes' => 'required|integer|min:0|max:15',
            'call_check_after_minutes' => 'required|integer|min:0|max:15',
            'call_post_check_minutes' => 'required|integer|min:2|max:60',
            'whatsapp_alerts_enabled' => 'nullable|boolean',
            'whatsapp_template_name' => 'nullable|string|max:120',
            'whatsapp_template_language' => 'nullable|string|max:16',
            'default_shift_start' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'default_shift_end' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ]);

        $settings = $this->shiftService->settings();
        $updatePayload = [
            'idle_cutoff_minutes' => (int) $data['idle_cutoff_minutes'],
            'background_flag_minutes' => (int) $data['background_flag_minutes'],
            'away_modal_min_minutes' => (int) $data['away_modal_min_minutes'],
            'away_modal_allow_snooze' => $request->boolean('away_modal_allow_snooze'),
            'nudge_after_minutes' => (int) $data['nudge_after_minutes'],
            'escalate_after_minutes' => (int) $data['escalate_after_minutes'],
            'mid_shift_drop_minutes' => (int) $data['mid_shift_drop_minutes'],
            'call_check_before_minutes' => (int) $data['call_check_before_minutes'],
            'call_check_after_minutes' => (int) $data['call_check_after_minutes'],
            'call_post_check_minutes' => (int) $data['call_post_check_minutes'],
            'whatsapp_alerts_enabled' => $request->boolean('whatsapp_alerts_enabled'),
            'whatsapp_template_name' => trim((string) ($data['whatsapp_template_name'] ?? '')) ?: null,
            'whatsapp_template_language' => trim((string) ($data['whatsapp_template_language'] ?? 'en')) ?: 'en',
            'default_shift_start' => $data['default_shift_start'],
            'default_shift_end' => $data['default_shift_end'],
        ];
        if (Schema::hasColumn('staff_shift_settings', 'mobile_shift_alert_minutes') && isset($data['mobile_shift_alert_minutes'])) {
            $updatePayload['mobile_shift_alert_minutes'] = (int) $data['mobile_shift_alert_minutes'];
        }
        if (Schema::hasColumn('staff_shift_settings', 'offline_timeout_minutes') && isset($data['offline_timeout_minutes'])) {
            $updatePayload['offline_timeout_minutes'] = (int) $data['offline_timeout_minutes'];
        }
        $settings->update($updatePayload);

        $this->shiftService->clearCache();
        Toastr::success('Shift & activity settings saved.');

        return redirect()->route('admin.staff-activity.settings');
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:80',
            'start_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'start_time_2' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time_2' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'grace_minutes' => 'required|integer|min:0|max:60',
            'max_break_minutes' => 'required|integer|min:5|max:180',
        ]);

        $rawSlots = [['start' => $data['start_time'], 'end' => $data['end_time']]];
        if (! empty($data['start_time_2']) && ! empty($data['end_time_2'])) {
            $rawSlots[] = ['start' => $data['start_time_2'], 'end' => $data['end_time_2']];
        }
        $normalizedSlots = EmployeeShiftService::normalizeSlots($rawSlots);

        $createPayload = [
            'name' => $data['name'],
            'start_time' => $normalizedSlots[0]['start'] ?? $data['start_time'],
            'end_time' => $normalizedSlots[count($normalizedSlots) - 1]['end'] ?? $data['end_time'],
            'grace_minutes' => (int) $data['grace_minutes'],
            'max_break_minutes' => (int) $data['max_break_minutes'],
            'is_active' => true,
        ];
        if (Schema::hasColumn('people_shift_templates', 'shift_slots')) {
            $createPayload['shift_slots'] = $normalizedSlots;
        }

        PeopleShiftTemplate::query()->create($createPayload);
        $this->shiftService->clearCache();
        Toastr::success('Shift template created.');

        return redirect()->route('admin.staff-activity.shifts', ['tab' => 'templates']);
    }

    public function updateTemplate(Request $request, PeopleShiftTemplate $template): RedirectResponse
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:80',
            'start_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'start_time_2' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time_2' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'grace_minutes' => 'required|integer|min:0|max:60',
            'max_break_minutes' => 'required|integer|min:5|max:180',
        ]);

        $rawSlots = [['start' => $data['start_time'], 'end' => $data['end_time']]];
        if (! empty($data['start_time_2']) && ! empty($data['end_time_2'])) {
            $rawSlots[] = ['start' => $data['start_time_2'], 'end' => $data['end_time_2']];
        }
        $normalizedSlots = EmployeeShiftService::normalizeSlots($rawSlots);
        if ($normalizedSlots === []) {
            Toastr::error('Please enter valid shift start and end times (End must be after Start).');

            return redirect()->route('admin.staff-activity.shifts', ['tab' => 'templates']);
        }

        $updatePayload = [
            'name' => $data['name'],
            'start_time' => $normalizedSlots[0]['start'],
            'end_time' => $normalizedSlots[count($normalizedSlots) - 1]['end'],
            'grace_minutes' => (int) $data['grace_minutes'],
            'max_break_minutes' => (int) $data['max_break_minutes'],
        ];
        if (Schema::hasColumn('people_shift_templates', 'shift_slots')) {
            $updatePayload['shift_slots'] = $normalizedSlots;
        }

        $template->update($updatePayload);
        $this->shiftService->clearCache();
        Toastr::success('Shift template updated.');

        return redirect()->route('admin.staff-activity.shifts', ['tab' => 'templates']);
    }

    public function deleteTemplate(Request $request, PeopleShiftTemplate $template): RedirectResponse
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        PeopleProfile::query()->where('shift_template_id', $template->id)->update(['shift_template_id' => null]);
        $template->delete();
        Toastr::success('Shift template deleted.');

        return redirect()->route('admin.staff-activity.shifts', ['tab' => 'templates']);
    }

    public function saveRoster(Request $request): RedirectResponse
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        $rows = (array) $request->input('roster', []);
        foreach ($rows as $userId => $row) {
            $profile = PeopleProfile::query()->where('user_id', (string) $userId)->first();
            if (! $profile) {
                continue;
            }
            $start = trim((string) ($row['shift_start_time'] ?? ''));
            $end = trim((string) ($row['shift_end_time'] ?? ''));

            $profile->update([
                'shift_template_id' => ! empty($row['shift_template_id']) ? (string) $row['shift_template_id'] : null,
                'shift_start_time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) ? $start : null,
                'shift_end_time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) ? $end : null,
                'require_panel_login' => ! empty($row['require_panel_login']),
            ]);
        }

        $this->shiftService->clearCache();
        Toastr::success('Employee shift roster updated.');

        return redirect()->route('admin.staff-activity.shifts');
    }

    public function storeOverride(Request $request): RedirectResponse
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        $data = $request->validate([
            'user_id' => 'required|uuid',
            'shift_date' => 'required|date',
            'start_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'is_off' => 'nullable|boolean',
            'note' => 'nullable|string|max:255',
        ]);

        PeopleShiftOverride::query()->updateOrCreate(
            ['user_id' => $data['user_id'], 'shift_date' => $data['shift_date']],
            [
                'start_time' => $request->boolean('is_off') ? null : ($data['start_time'] ?? null),
                'end_time' => $request->boolean('is_off') ? null : ($data['end_time'] ?? null),
                'is_off' => $request->boolean('is_off'),
                'note' => $data['note'] ?? null,
                'created_by' => (string) $request->user()->id,
            ]
        );

        $this->shiftService->clearCache();
        Toastr::success('Date shift override saved.');

        return redirect()->route('admin.staff-activity.shifts');
    }

    public function deleteOverride(Request $request, PeopleShiftOverride $override): RedirectResponse
    {
        if (! $this->isSuperAdmin($request->user())) {
            abort(403);
        }

        $override->delete();
        $this->shiftService->clearCache();
        Toastr::success('Override removed.');

        return redirect()->route('admin.staff-activity.shifts');
    }

    public function runCallAudit(Request $request): RedirectResponse
    {
        if (! $this->canManageAll($request->user())) {
            abort(403);
        }

        $count = $this->callAuditService->auditRecentCalls(48, 300);
        Toastr::success("Audited {$count} answered Superfone calls.");

        return back();
    }
}
