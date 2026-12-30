<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Services\EmployeeShiftService;
use Modules\AdminModule\Services\StaffCallCoverageService;
use Modules\AdminModule\Services\StaffDeviceService;
use Modules\AdminModule\Services\StaffPresenceService;

class StaffPresenceController extends Controller
{
    public function __construct(
        private readonly StaffPresenceService $presenceService,
        private readonly EmployeeShiftService $shiftService,
        private readonly StaffCallCoverageService $callCoverageService,
        private readonly StaffDeviceService $deviceService,
    ) {}

    public function heartbeat(Request $request): JsonResponse
    {
        $request->validate([
            'page' => 'nullable|string|max:255',
            'url_path' => 'nullable|string|max:255',
            'visibility' => 'nullable|in:visible,hidden',
            'idle_seconds' => 'nullable|integer|min:0|max:86400',
            'device_type' => 'nullable|in:desktop,mobile',
            'device_key' => 'nullable|string|max:64',
            'is_coarse_pointer' => 'nullable|boolean',
            'has_hover' => 'nullable|boolean',
            'max_touch_points' => 'nullable|integer|min:0|max:50',
            'screen_min_px' => 'nullable|integer|min:0|max:20000',
            'viewport_width' => 'nullable|integer|min:0|max:20000',
            'ua_mobile' => 'nullable|boolean',
            'interval_seconds' => 'nullable|integer|min:0|max:300',
            'mouse_moves' => 'nullable|integer|min:0|max:5000',
            'mouse_distance_px' => 'nullable|integer|min:0|max:500000',
            'meaningful_clicks' => 'nullable|integer|min:0|max:2000',
            'dead_clicks' => 'nullable|integer|min:0|max:2000',
            'keystrokes' => 'nullable|integer|min:0|max:10000',
            'scrolls' => 'nullable|integer|min:0|max:5000',
            'touch_events' => 'nullable|integer|min:0|max:5000',
            'tab_switches' => 'nullable|integer|min:0|max:500',
            'route_changes' => 'nullable|integer|min:0|max:200',
            'same_url_seconds' => 'nullable|integer|min:0|max:65000',
            'near_cutoff_resets' => 'nullable|integer|min:0|max:50',
        ]);

        $resolvedDevice = $this->deviceService->resolveDevice($request, [
            'device_type' => $request->input('device_type'),
            'is_coarse_pointer' => $request->has('is_coarse_pointer') ? $request->boolean('is_coarse_pointer') : null,
            'has_hover' => $request->has('has_hover') ? $request->boolean('has_hover') : null,
            'max_touch_points' => $request->has('max_touch_points') ? (int) $request->input('max_touch_points') : 0,
            'screen_min_px' => $request->has('screen_min_px') ? (int) $request->input('screen_min_px') : 0,
            'viewport_width' => $request->has('viewport_width') ? (int) $request->input('viewport_width') : 0,
            'ua_mobile' => $request->has('ua_mobile') && $request->input('ua_mobile') !== '' ? $request->boolean('ua_mobile') : null,
        ]);

        $user = $request->user();
        $this->presenceService->heartbeat($user, $request->input('page'), [
            'visibility' => $request->input('visibility', 'visible'),
            'idle_seconds' => (int) $request->input('idle_seconds', 0),
            'url_path' => $request->input('url_path'),
            'device_key' => $request->input('device_key'),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'device_type' => $resolvedDevice['device_type'],
            'is_desktop_mode_spoof' => $resolvedDevice['is_desktop_mode_spoof'],
            'device_label' => $resolvedDevice['device_label'],
            'platform' => $resolvedDevice['platform'],
            'browser' => $resolvedDevice['browser'],
            'user_agent' => $resolvedDevice['user_agent'],
            'ip_address' => $request->ip(),
            'interval_seconds' => (int) $request->input('interval_seconds', 45),
            'mouse_moves' => (int) $request->input('mouse_moves', 0),
            'mouse_distance_px' => (int) $request->input('mouse_distance_px', 0),
            'meaningful_clicks' => (int) $request->input('meaningful_clicks', 0),
            'dead_clicks' => (int) $request->input('dead_clicks', 0),
            'keystrokes' => (int) $request->input('keystrokes', 0),
            'scrolls' => (int) $request->input('scrolls', 0),
            'touch_events' => (int) $request->input('touch_events', 0),
            'tab_switches' => (int) $request->input('tab_switches', 0),
            'route_changes' => (int) $request->input('route_changes', 0),
            'same_url_seconds' => (int) $request->input('same_url_seconds', 0),
            'near_cutoff_resets' => (int) $request->input('near_cutoff_resets', 0),
        ]);

        $fresh = $user->fresh();
        $displayStatus = $this->presenceService->resolveDisplayStatus($fresh);
        $pendingGaps = $this->presenceService->pendingAwayGapsForUser($fresh);
        $settings = $this->shiftService->settings();
        $snoozeState = $this->presenceService->awaySnoozeStateForUser($fresh, $pendingGaps, (bool) $settings->away_modal_allow_snooze);
        $presenceTimer = $this->presenceService->currentUserPresenceTimerData($fresh);

        return response()->json([
            'status' => 1,
            'data' => [
                'presence_status' => $displayStatus,
                'presence_label' => $this->presenceService->contextualStatusLabel($fresh, $displayStatus),
                'is_off_shift' => $this->presenceService->isOffShiftNow($fresh),
                'presence_timer' => $presenceTimer,
                'pending_away_gaps' => $pendingGaps,
                'allow_snooze' => (bool) $snoozeState['can_snooze'],
                'away_snooze' => $snoozeState,
                'idle_cutoff_seconds' => $presenceTimer['idle_cutoff_seconds'],
            ],
        ]);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $request->validate([
            'status' => 'required|in:'.implode(',', StaffPresenceService::manualStatuses()),
            'reason_category' => 'nullable|string|max:64',
            'reason_note' => 'nullable|string|max:500',
            'expected_minutes' => 'nullable|integer|min:1|max:480',
        ]);

        $status = (string) $request->input('status');
        $reasonCategory = $request->input('reason_category');

        if ($status === StaffPresenceService::STATUS_ON_BREAK
            && (! is_string($reasonCategory) || trim($reasonCategory) === '' || ! in_array($reasonCategory, StaffPresencePeriod::AWAY_REASON_GROUPS['break'], true))
        ) {
            return response()->json([
                'status' => 0,
                'message' => 'Please select a valid break reason.',
            ], 422);
        }

        $this->presenceService->setStatus(
            user: $request->user(),
            status: $status,
            reasonCategory: $reasonCategory,
            reasonNote: $request->input('reason_note'),
            expectedMinutes: $request->filled('expected_minutes') ? (int) $request->input('expected_minutes') : null,
            ipAddress: $request->ip(),
            deviceType: $this->detectDevice($request),
        );

        $fresh = $request->user()->fresh();
        $displayStatus = $this->presenceService->resolveDisplayStatus($fresh);
        $presenceTimer = $this->presenceService->currentUserPresenceTimerData($fresh);

        return response()->json([
            'status' => 1,
            'message' => translate('Status_updated_successfully'),
            'data' => [
                'presence_status' => $displayStatus,
                'presence_label' => $this->presenceService->contextualStatusLabel($fresh, $displayStatus),
                'is_off_shift' => $this->presenceService->isOffShiftNow($fresh),
                'presence_timer' => $presenceTimer,
            ],
        ]);
    }

    public function pendingAway(Request $request): JsonResponse
    {
        $user = $request->user();
        $gaps = $this->presenceService->pendingAwayGapsForUser($user);
        $settings = $this->shiftService->settings();
        $snoozeState = $this->presenceService->awaySnoozeStateForUser($user, $gaps, (bool) $settings->away_modal_allow_snooze);

        return response()->json([
            'status' => 1,
            'data' => [
                'gaps' => $gaps,
                'allow_snooze' => (bool) $snoozeState['can_snooze'],
                'away_snooze' => $snoozeState,
                'categories' => StaffPresencePeriod::AWAY_REASON_CATEGORIES,
            ],
        ]);
    }

    /**
     * Consume the server-tracked 1x 2-minute snooze for the current pending away gaps.
     */
    public function snoozeAway(Request $request): JsonResponse
    {
        $result = $this->presenceService->snoozeAwayGapsForUser($request->user());

        if (! $result['allowed']) {
            return response()->json([
                'status' => 0,
                'code' => $result['reason'] ?? 'snooze_unavailable',
                'message' => $result['message'],
                'data' => [
                    'away_snooze' => $result['state'],
                ],
            ], 422);
        }

        return response()->json([
            'status' => 1,
            'message' => $result['message'],
            'data' => [
                'away_snooze' => $result['state'],
            ],
        ]);
    }

    public function submitAwayReason(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.period_id' => 'required|uuid',
            'items.*.reason_category' => 'required|string|max:64',
            'items.*.reason_note' => 'required|string|max:500',
            'items.*.call_proof' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,pdf|max:5120',
        ], [
            'items.*.reason_note.required' => 'Please enter brief details explaining this away gap.',
            'items.*.call_proof.mimes' => 'Call proof must be an image (JPG, PNG, WEBP, GIF) or PDF.',
            'items.*.call_proof.max' => 'Call proof file must be 5 MB or smaller.',
        ]);

        $user = $request->user();
        $preparedItems = [];

        foreach ($validated['items'] as $idx => $item) {
            if (mb_strlen(trim((string) ($item['reason_note'] ?? ''))) < 5) {
                return response()->json([
                    'status' => 0,
                    'message' => 'Please enter brief details (at least 5 characters) explaining this away gap.',
                ], 422);
            }

            $prepared = [
                'period_id' => (string) $item['period_id'],
                'reason_category' => (string) $item['reason_category'],
                'reason_note' => (string) $item['reason_note'],
            ];

            $proofFile = $request->file("items.{$idx}.call_proof");
            if ($proofFile && $proofFile->isValid() && ($item['reason_category'] ?? '') === 'phone_call') {
                $prepared['call_proof_path'] = $proofFile->store('staff-call-proofs/'.(string) $user->id, 'local');
                $prepared['call_proof_original_name'] = mb_substr((string) $proofFile->getClientOriginalName(), 0, 255);
            }

            $preparedItems[] = $prepared;
        }

        $saved = $this->presenceService->submitAwayExplanations($user, $preparedItems);
        $remaining = $this->presenceService->pendingAwayGapsForUser($user);
        $settings = $this->shiftService->settings();
        $snoozeState = $this->presenceService->awaySnoozeStateForUser($user, $remaining, (bool) $settings->away_modal_allow_snooze);

        return response()->json([
            'status' => 1,
            'message' => 'Away reason saved.',
            'data' => [
                'saved' => $saved,
                'pending_away_gaps' => $remaining,
                'allow_snooze' => (bool) $snoozeState['can_snooze'],
                'away_snooze' => $snoozeState,
            ],
        ]);
    }

    /**
     * Check whether a pending offline/idle gap has a verified Superfone or Direct/WhatsApp call log.
     */
    public function verifyGapCall(Request $request): JsonResponse
    {
        $request->validate([
            'period_id' => 'required|uuid',
        ]);

        $user = $request->user();
        $period = StaffPresencePeriod::query()
            ->where('id', (string) $request->input('period_id'))
            ->where('user_id', (string) $user->id)
            ->first();

        if (! $period) {
            return response()->json([
                'status' => 0,
                'message' => 'Away gap not found.',
            ], 404);
        }

        $minGapSeconds = max(60, ((int) $this->shiftService->settings()->away_modal_min_minutes) * 60);
        $verification = $this->callCoverageService->verifyPeriodForUser($user, $period, $minGapSeconds);
        $pendingGaps = $this->presenceService->pendingAwayGapsForUser($user);

        return response()->json([
            'status' => 1,
            'data' => array_merge($verification, [
                'pending_away_gaps' => $pendingGaps,
            ]),
        ]);
    }

    /**
     * Search Leads and Bookings so staff can quickly open the Direct Call Log modal pre-filled for an offline gap.
     */
    public function searchCallTargets(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $results = $this->callCoverageService->searchCallTargets($q, 10);

        return response()->json([
            'status' => 1,
            'data' => [
                'results' => $results,
            ],
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        if (! $this->presenceService->canManageAllStaffActivity($request->user())) {
            abort(403);
        }

        $dateParam = $request->query('date');
        $date = null;
        if ($dateParam) {
            try {
                $date = \Carbon\Carbon::parse((string) $dateParam, EmployeeShiftService::TIMEZONE);
            } catch (\Throwable) {
                $date = null;
            }
        }

        $staff = $this->presenceService->listStaffPresence();
        $board = $this->presenceService->listLiveShiftCommandCenter($date);

        return response()->json([
            'status' => 1,
            'data' => [
                'staff' => $staff,
                'board' => $board,
                'summary' => [
                    'online' => $staff->where('presence_status', StaffPresenceService::STATUS_ONLINE)->count(),
                    'idle' => $staff->where('presence_status', StaffPresenceService::STATUS_IDLE)->count(),
                    'background' => $staff->where('presence_status', StaffPresenceService::STATUS_BACKGROUND)->count(),
                    'away' => $staff->where('presence_status', StaffPresenceService::STATUS_AWAY)->count(),
                    'on_break' => $staff->where('presence_status', StaffPresenceService::STATUS_ON_BREAK)->count(),
                    'offline' => $staff->where('presence_status', StaffPresenceService::STATUS_OFFLINE)->count(),
                    'total' => $staff->count(),
                ],
            ],
        ]);
    }

    public function historyDates(Request $request): JsonResponse
    {
        if (! $this->presenceService->canManageAllStaffActivity($request->user())) {
            abort(403);
        }

        return response()->json([
            'status' => 1,
            'data' => [
                'dates' => $this->presenceService->listAvailableHistoryDates(),
            ],
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        if (! $this->presenceService->canManageAllStaffActivity($request->user())) {
            abort(403);
        }

        $request->validate([
            'date' => 'required|date|before_or_equal:today',
        ]);

        $date = $request->input('date');
        $staff = $this->presenceService->listStaffPresenceHistory($date);

        return response()->json([
            'status' => 1,
            'data' => [
                'date' => $date,
                'date_label' => \Carbon\Carbon::parse($date)->format('M j, Y'),
                'staff' => $staff,
            ],
        ]);
    }

    private function detectDevice(Request $request): string
    {
        $ua = strtolower((string) $request->userAgent());
        if (str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone')) {
            return 'mobile';
        }

        return 'desktop';
    }
}
