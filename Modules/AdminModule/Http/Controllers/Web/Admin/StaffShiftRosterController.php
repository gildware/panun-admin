<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\PeopleProfile;
use Modules\AdminModule\Entities\PeopleShiftOverride;
use Modules\AdminModule\Entities\PeopleShiftTemplate;
use Modules\AdminModule\Entities\PeopleShiftWeeklySchedule;
use Modules\AdminModule\Services\EmployeeShiftService;
use Modules\AdminModule\Services\PeopleWorkspace;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\UserManagement\Entities\User;

class StaffShiftRosterController extends Controller
{
    public function __construct(
        private readonly EmployeeShiftService $shiftService,
        private readonly StaffPresenceService $presenceService,
    ) {}

    private function canManageAll(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->user_type === 'super-admin') {
            return true;
        }

        if (Schema::hasTable('roles') && Schema::hasTable('employee_role_sections')) {
            return app(PeopleWorkspace::class)->isHr($user);
        }

        return false;
    }

    /**
     * Separate Employee Shift Roster page (accessible to both Admin/Managers and Employees).
     * - Monthly Date × Employee matrix (matching spreadsheet layout with split shifts & OFF pills)
     * - Live "Who Is Supposed to Be Online Right Now" banner
     * - Weekly Recurring Schedule editor (Admin/Manager only)
     * - Date Override modal (Admin/Manager only)
     */
    public function index(Request $request): Renderable
    {
        $actor = $request->user();
        $canManage = $this->canManageAll($actor);

        $monthParam = trim((string) $request->query('month', now(EmployeeShiftService::TIMEZONE)->format('Y-m')));
        try {
            $monthCarbon = preg_match('/^\d{4}-\d{2}$/', $monthParam)
                ? Carbon::createFromFormat('Y-m-d', $monthParam.'-01', EmployeeShiftService::TIMEZONE)->startOfMonth()
                : now(EmployeeShiftService::TIMEZONE)->startOfMonth();
        } catch (\Throwable) {
            $monthCarbon = now(EmployeeShiftService::TIMEZONE)->startOfMonth();
        }

        $activeTab = (string) $request->query('tab', 'monthly');
        if (! in_array($activeTab, ['monthly', 'weekly', 'templates'], true) || (in_array($activeTab, ['weekly', 'templates'], true) && ! $canManage)) {
            $activeTab = 'monthly';
        }

        $allStaff = User::query()
            ->ofType(ADMIN_USER_TYPES)
            ->where('is_active', 1)
            ->orderByRaw("CASE WHEN user_type = 'admin-employee' THEN 0 ELSE 1 END")
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email', 'user_type', 'staff_presence_status', 'last_seen_at']);

        if (Schema::hasTable('people_profiles') && $allStaff->isNotEmpty()) {
            try {
                app(PeopleWorkspace::class)->ensureMissingStaffFiles($allStaff);
            } catch (\Throwable) {
                // Keep page resilient if HR auxiliary tables are unavailable
            }
        }

        $profiles = $this->shiftService->profilesForUsers($allStaff);

        $filterEmployee = trim((string) $request->query('employee', ''));
        if ($filterEmployee === 'mine' && $actor) {
            $filterEmployee = (string) $actor->id;
        }

        $visibleStaff = $allStaff;
        if ($filterEmployee !== '' && $allStaff->contains(fn (User $u) => (string) $u->id === $filterEmployee)) {
            $visibleStaff = $allStaff->filter(fn (User $u) => (string) $u->id === $filterEmployee)->values();
        }

        $roster = $this->shiftService->buildMonthlyRoster($visibleStaff, $monthCarbon, $profiles);
        $weeklyMatrix = $this->shiftService->weeklyScheduleMatrixForUsers($allStaff, $profiles);
        $coverage = $this->shiftService->liveCoverageSnapshot(
            $allStaff,
            now(EmployeeShiftService::TIMEZONE),
            $profiles,
            includeLivePresence: $canManage
        );

        $templates = Schema::hasTable('people_shift_templates')
            ? PeopleShiftTemplate::query()->where('is_active', true)->orderBy('start_time')->get()
            : collect();

        $myTodayShift = $actor
            ? $this->shiftService->resolveShiftForUser($actor, now(EmployeeShiftService::TIMEZONE), $profiles->get((string) $actor->id))
            : null;
        $myWeekly = $actor ? ($weeklyMatrix[(string) $actor->id] ?? null) : null;

        return view('adminmodule::admin.staff-activity.shifts', [
            'actor' => $actor,
            'canManage' => $canManage,
            'activeTab' => $activeTab,
            'allStaff' => $allStaff,
            'visibleStaff' => $visibleStaff,
            'filterEmployee' => $filterEmployee,
            'profiles' => $profiles,
            'roster' => $roster,
            'weeklyMatrix' => $weeklyMatrix,
            'coverage' => $coverage,
            'templates' => $templates,
            'dayLabels' => PeopleShiftWeeklySchedule::DAYS,
            'dayShorts' => PeopleShiftWeeklySchedule::DAY_SHORT,
            'myTodayShift' => $myTodayShift,
            'myWeekly' => $myWeekly,
            'currentMonthStr' => now(EmployeeShiftService::TIMEZONE)->format('Y-m'),
        ]);
    }

    /**
     * Save recurring Mon–Sun weekly shift schedule for one employee (supports split shifts & OFF days).
     */
    public function saveWeekly(Request $request): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        if (! $this->canManageAll($actor)) {
            abort(403);
        }

        $data = $request->validate([
            'user_id' => 'required|uuid',
            'require_panel_login' => 'nullable|boolean',
            'shift_grace_minutes' => 'nullable|integer|min:0|max:60',
            'days' => 'required|array',
        ]);

        $targetUser = User::query()->ofType(ADMIN_USER_TYPES)->findOrFail($data['user_id']);
        $dayKeys = array_keys(PeopleShiftWeeklySchedule::DAYS);
        $prepared = [];
        $allWorkingSlots = [];

        foreach ($dayKeys as $dk) {
            $row = is_array($data['days'][$dk] ?? null) ? $data['days'][$dk] : [];
            $isOff = filter_var($row['is_off'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $slots = $isOff ? [] : EmployeeShiftService::normalizeSlots($row['slots'] ?? []);

            if (! $isOff && $slots === []) {
                $msg = 'Please enter at least one valid Start & End time for '.PeopleShiftWeeklySchedule::DAYS[$dk].', or mark it OFF.';
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['status' => 0, 'message' => $msg], 422);
                }
                Toastr::error($msg);

                return back()->withInput();
            }

            $prepared[$dk] = [
                'is_off' => $isOff,
                'slots' => $slots,
            ];

            if (! $isOff && $slots !== []) {
                $allWorkingSlots[] = $slots;
            }
        }

        DB::transaction(function () use ($targetUser, $actor, $prepared, $allWorkingSlots, $data, $request) {
            foreach ($prepared as $dk => $item) {
                PeopleShiftWeeklySchedule::query()->updateOrCreate(
                    [
                        'user_id' => (string) $targetUser->id,
                        'day_of_week' => $dk,
                    ],
                    [
                        'is_off' => $item['is_off'],
                        'shift_slots' => $item['is_off'] ? null : $item['slots'],
                        'updated_by' => (string) $actor->id,
                    ]
                );
            }

            if (Schema::hasTable('people_profiles')) {
                $profile = PeopleProfile::query()->firstOrCreate(['user_id' => (string) $targetUser->id]);
                $update = [];
                if ($request->has('require_panel_login')) {
                    $update['require_panel_login'] = $request->boolean('require_panel_login');
                }
                if ($request->filled('shift_grace_minutes')) {
                    $update['shift_grace_minutes'] = (int) $data['shift_grace_minutes'];
                }
                if ($allWorkingSlots !== []) {
                    $primarySlots = $allWorkingSlots[0];
                    $update['shift_start_time'] = $primarySlots[0]['start'];
                    $update['shift_end_time'] = $primarySlots[count($primarySlots) - 1]['end'];
                    if (Schema::hasColumn('people_profiles', 'shift_slots')) {
                        $update['shift_slots'] = $primarySlots;
                    }
                }
                if (Schema::hasColumn('people_profiles', 'week_off_override')) {
                    $weeklyOffDays = [];
                    foreach ($prepared as $dk => $item) {
                        if (! empty($item['is_off'])) {
                            $weeklyOffDays[] = $dk;
                        }
                    }
                    $update['week_off_override'] = $weeklyOffDays;
                }
                if ($update !== []) {
                    $profile->update($update);
                }
            }
        });

        $this->shiftService->clearCache();

        $empName = trim($targetUser->first_name.' '.$targetUser->last_name) ?: ($targetUser->email ?? 'Employee');

        if ($request->expectsJson() || $request->ajax()) {
            $summary = [];
            foreach ($prepared as $dk => $item) {
                $mins = $item['is_off'] ? 0 : EmployeeShiftService::slotsTotalMinutes($item['slots']);
                $summary[$dk] = [
                    'is_off' => $item['is_off'],
                    'slots' => $item['slots'],
                    'human_label' => $item['is_off'] ? 'OFF' : EmployeeShiftService::formatHumanSlots($item['slots']),
                    'hours_label' => $item['is_off'] ? '0h' : EmployeeShiftService::formatHoursMinutes($mins),
                ];
            }

            return response()->json([
                'status' => 1,
                'message' => "Weekly shift schedule saved for {$empName}.",
                'data' => [
                    'user_id' => (string) $targetUser->id,
                    'days' => $summary,
                ],
            ]);
        }

        Toastr::success("Weekly shift schedule saved for {$empName}.");

        return redirect()->route('admin.staff-activity.shifts', [
            'month' => (string) $request->input('month', now(EmployeeShiftService::TIMEZONE)->format('Y-m')),
            'tab' => 'weekly',
        ]);
    }

    /**
     * Save a date-specific shift override (single day or date range, split shifts or Day Off).
     */
    public function saveOverride(Request $request): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        if (! $this->canManageAll($actor)) {
            abort(403);
        }

        $data = $request->validate([
            'user_id' => 'required|uuid',
            'shift_date' => 'required|date',
            'shift_date_end' => 'nullable|date|after_or_equal:shift_date',
            'is_off' => 'nullable|boolean',
            'slots' => 'nullable|array|max:4',
            'note' => 'nullable|string|max:255',
        ]);

        $targetUser = User::query()->ofType(ADMIN_USER_TYPES)->findOrFail($data['user_id']);
        $isOff = $request->boolean('is_off');
        $slots = $isOff ? [] : EmployeeShiftService::normalizeSlots($data['slots'] ?? []);

        if (! $isOff && $slots === []) {
            $msg = 'Please enter at least one valid shift slot (Start & End) or mark the day as OFF.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['status' => 0, 'message' => $msg], 422);
            }
            Toastr::error($msg);

            return back();
        }

        $startDate = Carbon::parse($data['shift_date'], EmployeeShiftService::TIMEZONE)->startOfDay();
        $endDate = ! empty($data['shift_date_end'])
            ? Carbon::parse($data['shift_date_end'], EmployeeShiftService::TIMEZONE)->startOfDay()
            : $startDate->copy();

        if ($startDate->diffInDays($endDate) > 31) {
            $msg = 'Date range override cannot exceed 31 days at once.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['status' => 0, 'message' => $msg], 422);
            }
            Toastr::error($msg);

            return back();
        }

        $note = trim((string) ($data['note'] ?? '')) ?: null;
        $hasSlotsCol = Schema::hasColumn('people_shift_overrides', 'shift_slots');
        $affectedDates = [];

        DB::transaction(function () use ($startDate, $endDate, $targetUser, $isOff, $slots, $note, $actor, $hasSlotsCol, &$affectedDates) {
            $cursor = $startDate->copy();
            while ($cursor->lte($endDate)) {
                $dateStr = $cursor->toDateString();
                $payload = [
                    'start_time' => $isOff ? null : $slots[0]['start'],
                    'end_time' => $isOff ? null : $slots[count($slots) - 1]['end'],
                    'is_off' => $isOff,
                    'note' => $note,
                    'created_by' => (string) $actor->id,
                ];
                if ($hasSlotsCol) {
                    $payload['shift_slots'] = $isOff ? null : $slots;
                }

                PeopleShiftOverride::query()->updateOrCreate(
                    ['user_id' => (string) $targetUser->id, 'shift_date' => $dateStr],
                    $payload
                );

                $affectedDates[] = $dateStr;
                $cursor->addDay();
            }
        });

        $this->shiftService->clearCache();

        if ($request->expectsJson() || $request->ajax()) {
            $updatedCells = [];
            foreach ($affectedDates as $dateStr) {
                $resolved = $this->shiftService->resolveShiftForUser($targetUser, Carbon::parse($dateStr, EmployeeShiftService::TIMEZONE));
                $updatedCells[] = $this->formatCellResponse((string) $targetUser->id, $dateStr, $resolved);
            }

            return response()->json([
                'status' => 1,
                'message' => count($affectedDates) === 1
                    ? 'Shift override saved.'
                    : count($affectedDates).' day overrides saved.',
                'data' => [
                    'cells' => $updatedCells,
                ],
            ]);
        }

        Toastr::success(count($affectedDates) === 1 ? 'Shift override saved.' : count($affectedDates).' day overrides saved.');

        return redirect()->route('admin.staff-activity.shifts', [
            'month' => $startDate->format('Y-m'),
        ]);
    }

    /**
     * Remove a date-specific override so the cell reverts to the employee's recurring weekly schedule.
     */
    public function clearOverride(Request $request): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        if (! $this->canManageAll($actor)) {
            abort(403);
        }

        $data = $request->validate([
            'user_id' => 'required|uuid',
            'shift_date' => 'required|date',
        ]);

        $targetUser = User::query()->ofType(ADMIN_USER_TYPES)->findOrFail($data['user_id']);
        $date = Carbon::parse($data['shift_date'], EmployeeShiftService::TIMEZONE);
        $dateStr = $date->toDateString();

        PeopleShiftOverride::query()
            ->where('user_id', (string) $targetUser->id)
            ->whereDate('shift_date', $dateStr)
            ->delete();

        $this->shiftService->clearCache();

        $resolved = $this->shiftService->resolveShiftForUser($targetUser, $date);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 1,
                'message' => 'Override cleared. Reverted to weekly schedule.',
                'data' => [
                    'cell' => $this->formatCellResponse((string) $targetUser->id, $dateStr, $resolved),
                ],
            ]);
        }

        Toastr::success('Override cleared. Reverted to weekly schedule.');

        return redirect()->route('admin.staff-activity.shifts', [
            'month' => $date->format('Y-m'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $shift
     * @return array<string, mixed>
     */
    private function formatCellResponse(string $userId, string $dateStr, array $shift): array
    {
        return [
            'user_id' => $userId,
            'date' => $dateStr,
            'is_scheduled' => (bool) $shift['is_scheduled'],
            'day_status' => (string) $shift['day_status'],
            'day_status_label' => (string) $shift['day_status_label'],
            'human_window_label' => (string) ($shift['human_window_label'] ?? $shift['window_label']),
            'window_label' => (string) $shift['window_label'],
            'total_hours_label' => (string) ($shift['total_hours_label'] ?? '0h'),
            'raw_slots' => $shift['raw_slots'] ?? [],
            'is_split_shift' => (bool) ($shift['is_split_shift'] ?? false),
            'is_override' => (bool) ($shift['is_override'] ?? false),
            'override_note' => $shift['override_note'] ?? null,
            'source' => (string) ($shift['source'] ?? 'default'),
        ];
    }
}
