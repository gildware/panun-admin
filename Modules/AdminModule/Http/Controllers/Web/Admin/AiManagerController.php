<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerDigest;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AiManager\AiManagerAuditService;
use Modules\AdminModule\Services\AiManager\AiManagerDashboardService;
use Modules\AdminModule\Services\AiManager\AiManagerDigestService;
use Modules\AdminModule\Services\AiManager\AiManagerFindingService;
use Modules\AdminModule\Services\AiManager\AiManagerIssuePresenter;
use Modules\AdminModule\Services\Assistant\AdminAssistantAccess;
use Modules\UserManagement\Entities\User;

class AiManagerController extends Controller
{
    private const AREAS = [
        'lead' => ['lead'],
        'booking' => ['booking', 'booking_followup'],
        'call' => ['call'],
        'provider' => ['provider'],
        'whatsapp' => ['whatsapp_user'],
        'task' => ['task_ticket'],
        'customer' => ['customer'],
        'intake' => ['web_request'],
    ];

    private const SORTS = ['severity', 'oldest', 'newest', 'recent', 'title', 'rule'];

    private const STATUSES = ['open', 'snoozed', 'dismissed', 'resolved', 'all'];

    private const SEVERITIES = ['urgent', 'critical', 'high', 'medium', 'low'];

    private const AGES = ['hour', 'today', 'day', 'week', 'older_day', 'older_week'];

    private const PER_PAGE = [10, 25, 50];

    public function __construct(
        private readonly AiManagerFindingService $findings,
        private readonly AiManagerDigestService $digests,
        private readonly AiManagerIssuePresenter $issues,
    ) {}

    public function myIssues(Request $request): Renderable
    {
        /** @var User $user */
        $user = auth()->user();
        $isSuper = $user->user_type === 'super-admin';
        $filters = $this->filters($request, $isSuper);

        $visible = $this->visibleQuery($user, $isSuper);
        $summary = $this->summary(clone $visible);

        $query = clone $visible;
        $this->applyFilters($query, $filters, $user, $isSuper);
        $this->applySort($query, $filters['sort']);

        $findings = $query
            ->with(['owner:id,first_name,last_name'])
            ->paginate($filters['per_page'])
            ->appends($this->queryParams($filters));

        $rules = collect(config('ai_manager.rules', []))
            ->mapWithKeys(fn (array $rule, string $key) => [$key => (string) ($rule['title'] ?? $key)])
            ->all();

        $employees = User::query()
            ->whereIn('user_type', ['super-admin', 'admin-employee'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name']);

        return view('adminmodule::admin.ai-manager.my-issues', [
            'findings' => $findings,
            'issueDetails' => $this->issues->forFindings($findings),
            'isSuper' => $isSuper,
            'filters' => $filters,
            'summary' => $summary,
            'rules' => $rules,
            'employees' => $employees,
            'areas' => array_keys(self::AREAS),
            'activeFilterCount' => $this->activeFilterCount($filters),
            'latestDigest' => $this->digests->latestFor($user),
            'latestDailyWork' => $this->latestDailyWork($user),
        ]);
    }

    public function digests(): Renderable
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless(\Illuminate\Support\Facades\Schema::hasTable('ai_manager_digests'), 404);
        $query = AiManagerDigest::query()->orderByDesc('digest_date')->orderByDesc('created_at');
        if ($user->user_type !== 'super-admin') {
            $query->where('user_id', $user->id);
        } else {
            $query->where(function ($inner) use ($user) {
                $inner->where('kind', '!=', \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_EMPLOYEE)
                    ->orWhere('user_id', $user->id);
            });
        }

        return view('adminmodule::admin.ai-manager.digests', [
            'digests' => $query->with('user:id,first_name,last_name')->paginate(20),
            'isSuper' => $user->user_type === 'super-admin',
        ]);
    }

    private function latestDailyWork(User $user): ?AiManagerDigest
    {
        if (! Schema::hasTable('ai_manager_digests')) {
            return null;
        }

        return $this->dailyWorkReports()->getCollection()->first();
    }

    public function dailyReport(): Renderable
    {
        /** @var User $user */
        $user = auth()->user();
        $this->assertDailyReportAccess($user);
        abort_unless(Schema::hasTable('ai_manager_digests'), 404);

        $reports = $this->dailyWorkReports();
        $latest = $reports->getCollection()->first();

        return view('adminmodule::admin.ai-manager.daily-report', [
            'digest' => $latest,
            'reports' => $reports,
            'isTeam' => true,
        ]);
    }

    public function showDailyReport(string $digest): Renderable|RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $this->assertDailyReportAccess($user);
        abort_unless(Schema::hasTable('ai_manager_digests'), 404);
        $row = AiManagerDigest::query()->with('user:id,first_name,last_name')->findOrFail($digest);
        abort_unless(in_array($row->kind, [
            \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_TEAM,
            \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_EMPLOYEE,
        ], true), 404);

        if ($row->kind === \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_EMPLOYEE) {
            $team = $this->teamReportForDate($row->digest_date?->toDateString());

            return redirect()->route(
                $team ? 'admin.ai-manager.daily-report.show' : 'admin.ai-manager.daily-report',
                $team ? [$team->id] : []
            );
        }

        $reports = $this->dailyWorkReports();

        return view('adminmodule::admin.ai-manager.daily-report', [
            'digest' => $row,
            'reports' => $reports,
            'isTeam' => true,
        ]);
    }

    public function showDigest(string $digest): Renderable|RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $row = AiManagerDigest::query()->with('user:id,first_name,last_name')->findOrFail($digest);

        if (in_array($row->kind, [
            \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_TEAM,
            \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_EMPLOYEE,
        ], true)) {
            $this->assertDailyReportAccess($user);

            return redirect()->route('admin.ai-manager.daily-report.show', $row->id);
        }

        abort_unless($user->user_type === 'super-admin' || (string) $row->user_id === (string) $user->id, 403);

        return view('adminmodule::admin.ai-manager.digest-show', [
            'digest' => $row,
        ]);
    }

    private function assertDailyReportAccess(?User $user): void
    {
        abort_unless($user && in_array($user->user_type, ['super-admin', 'admin-employee'], true), 403);
    }

    private function dailyWorkReports(): LengthAwarePaginator
    {
        $rows = AiManagerDigest::query()
            ->where('kind', \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_TEAM)
            ->orderByDesc('digest_date')
            ->orderByDesc('created_at')
            ->get()
            ->unique(fn (AiManagerDigest $row) => optional($row->digest_date)->toDateString())
            ->values();

        $page = max(1, (int) request('page', 1));
        $perPage = 14;

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    private function teamReportForDate(?string $date): ?AiManagerDigest
    {
        if (! $date) {
            return null;
        }

        return AiManagerDigest::query()
            ->where('kind', \Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService::KIND_TEAM)
            ->whereDate('digest_date', $date)
            ->orderByDesc('created_at')
            ->first();
    }

    public function dashboard(AiManagerDashboardService $dashboard): Renderable
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user && ($user->user_type === 'super-admin' || AdminAssistantAccess::seesTeamFindings($user)), 403);

        return view('adminmodule::admin.ai-manager.dashboard', [
            'dash' => $dashboard->build(),
        ]);
    }

    public function run(Request $request, AiManagerAuditService $audit): RedirectResponse
    {
        $result = $audit->run();
        $user = auth()->user();
        $isSuper = $user?->user_type === 'super-admin';
        $filters = $this->filters($request, (bool) $isSuper);

        return redirect()
            ->route('admin.ai-manager.my-issues', $this->queryParams($filters))
            ->with('success', 'Checked '.$result['rules'].' rules. '.$result['found'].' open issues, '.$result['resolved'].' closed.');
    }

    public function recordFindings(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $entityType = (string) $request->query('entity_type', '');
        $entityId = (string) $request->query('entity_id', '');
        $rows = $this->findings->forRecord($user, $entityType, $entityId);

        return response()->json([
            'ok' => true,
            'count' => $rows->count(),
            'issues' => $rows->map(fn (AiManagerFinding $finding) => $this->findings->present($finding))->all(),
        ]);
    }

    public function snooze(Request $request, AiManagerFinding $finding): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $data = $request->validate([
            'preset' => 'nullable|in:hour,today,date',
            'until' => 'nullable|string|max:40',
        ]);
        $this->findings->snooze($user, $finding, (string) ($data['preset'] ?? 'hour'), $data['until'] ?? null);

        return $this->actionResponse($request, 'Issue snoozed.');
    }

    public function dismiss(Request $request, AiManagerFinding $finding): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();
        $data = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);
        $this->findings->dismiss($user, $finding, (string) $data['reason']);

        return $this->actionResponse($request, 'Issue dismissed.');
    }

    public function recheck(Request $request, AiManagerFinding $finding, AiManagerAuditService $audit): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($this->findings->canAct($user, $finding) || $user->user_type === 'super-admin', 403);

        $visible = $this->visibleQuery($user, $user->user_type === 'super-admin')->whereKey($finding->id)->exists();
        abort_unless($visible, 403);

        $result = $audit->recheckFinding($finding);

        return back()->with('success', $result['message']);
    }

    private function actionResponse(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'count' => $this->findings->openCount($request->user()),
            ]);
        }

        return back()->with('success', $message);
    }

    private function visibleQuery(User $user, bool $isSuper): Builder
    {
        return AiManagerFinding::query()
            ->excludingRetired()
            ->when(! $isSuper, function (Builder $query) use ($user) {
                $query->where(function (Builder $inner) use ($user) {
                    $inner->where('owner_user_id', $user->id)->orWhereNull('owner_user_id');
                });
            });
    }

    /**
     * @return array{status: string, severity: string, area: string, rule: string, owner: string, age: string, q: string, sort: string, per_page: int}
     */
    private function filters(Request $request, bool $isSuper): array
    {
        $status = (string) $request->query('status', 'open');
        $severity = (string) $request->query('severity', '');
        $area = (string) $request->query('area', '');
        $rule = (string) $request->query('rule', '');
        $owner = (string) $request->query('owner', '');
        $age = (string) $request->query('age', '');
        $sort = (string) $request->query('sort', 'severity');
        $perPage = (int) $request->query('per_page', 25);
        $q = trim((string) $request->query('q', ''));

        $ruleKeys = array_keys(config('ai_manager.rules', []));
        $ownerAllowed = ['', 'mine', 'unassigned'];
        if ($owner !== '' && ! in_array($owner, $ownerAllowed, true)) {
            $ownerExists = User::query()
                ->where('id', $owner)
                ->whereIn('user_type', ['super-admin', 'admin-employee'])
                ->exists();
            if ($ownerExists && ($isSuper || $owner === (string) auth()->id())) {
                $ownerAllowed[] = $owner;
            }
        }

        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : 'open',
            'severity' => in_array($severity, self::SEVERITIES, true) ? $severity : '',
            'area' => array_key_exists($area, self::AREAS) ? $area : '',
            'rule' => in_array($rule, $ruleKeys, true) ? $rule : '',
            'owner' => in_array($owner, $ownerAllowed, true) ? $owner : '',
            'age' => in_array($age, self::AGES, true) ? $age : '',
            'q' => mb_substr($q, 0, 80),
            'sort' => in_array($sort, self::SORTS, true) ? $sort : 'severity',
            'per_page' => in_array($perPage, self::PER_PAGE, true) ? $perPage : 25,
        ];
    }

    /**
     * @param  array{status: string, severity: string, area: string, rule: string, owner: string, age: string, q: string, sort: string, per_page: int}  $filters
     */
    private function applyFilters(Builder $query, array $filters, User $user, bool $isSuper): void
    {
        if ($filters['status'] === 'open') {
            $query->currentlyOpen();
        } elseif ($filters['status'] === 'snoozed') {
            $query->where('status', 'snoozed')->where('snoozed_until', '>', now());
        } elseif ($filters['status'] === 'resolved') {
            $query->whereIn('status', ['resolved', 'auto_resolved']);
        } elseif ($filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if ($filters['severity'] === 'urgent') {
            $query->whereIn('severity', ['critical', 'high']);
        } elseif ($filters['severity'] !== '') {
            $query->where('severity', $filters['severity']);
        }

        if ($filters['area'] !== '') {
            $query->whereIn('entity_type', self::AREAS[$filters['area']]);
        }

        if ($filters['rule'] !== '') {
            $query->where('rule_key', $filters['rule']);
        }

        if ($filters['owner'] === 'mine') {
            $query->where('owner_user_id', $user->id);
        } elseif ($filters['owner'] === 'unassigned') {
            $query->whereNull('owner_user_id');
        } elseif ($filters['owner'] !== '') {
            $query->where('owner_user_id', $filters['owner']);
        }

        $ageColumn = $filters['status'] === 'resolved' ? 'resolved_at' : 'first_detected_at';
        match ($filters['age']) {
            'hour' => $query->where($ageColumn, '>=', now()->subHour()),
            'today' => $query->where($ageColumn, '>=', now()->startOfDay()),
            'day' => $query->where($ageColumn, '>=', now()->subDay()),
            'week' => $query->where($ageColumn, '>=', now()->subDays(7)),
            'older_day' => $query->where($ageColumn, '<', now()->subDay()),
            'older_week' => $query->where($ageColumn, '<', now()->subDays(7)),
            default => null,
        };

        if ($filters['q'] !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(function (Builder $inner) use ($filters, $like) {
                if (ctype_digit($filters['q'])) {
                    $inner->where('entity_id', $filters['q'])
                        ->orWhere('title', 'like', '%#'.addcslashes($filters['q'], '%_\\').'%')
                        ->orWhere('problem', 'like', '%#'.addcslashes($filters['q'], '%_\\').'%');
                } else {
                    $inner->where('title', 'like', $like)
                        ->orWhere('problem', 'like', $like)
                        ->orWhere('entity_id', 'like', $like)
                        ->orWhere('rule_key', 'like', $like);
                }

                $this->orWhereRelatedSearch($inner, $like);
            });
        }
    }

    private function orWhereRelatedSearch(Builder $query, string $like): void
    {
        if (Schema::hasTable('leads')) {
            $leadIds = DB::table('leads')
                ->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('phone_number', 'like', $like);
                })
                ->limit(200)
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all();
            if ($leadIds !== []) {
                $query->orWhere(function (Builder $inner) use ($leadIds) {
                    $inner->where('entity_type', 'lead')->whereIn('entity_id', $leadIds);
                });
            }
        }

        if (Schema::hasTable('whatsapp_users')) {
            $whatsapp = DB::table('whatsapp_users')
                ->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('phone', 'like', $like);
                })
                ->limit(200)
                ->get(['id', 'phone']);
            $whatsappIds = $whatsapp->pluck('id')->map(fn ($id) => (string) $id)->all();
            $whatsappPhones = $whatsapp->pluck('phone')->filter()->map(fn ($phone) => (string) $phone)->all();
            $whatsappKeys = array_values(array_unique(array_merge($whatsappIds, $whatsappPhones)));
            if ($whatsappKeys !== []) {
                $query->orWhere(function (Builder $inner) use ($whatsappKeys) {
                    $inner->where('entity_type', 'whatsapp_user')->whereIn('entity_id', $whatsappKeys);
                });
            }
        }

        if (Schema::hasTable('bookings')) {
            $bookingIds = DB::table('bookings')->where('readable_id', 'like', $like)->limit(200)->pluck('id')->map(fn ($id) => (string) $id)->all();
            if (Schema::hasTable('users')) {
                $customerIds = DB::table('users')
                    ->where(function ($inner) use ($like) {
                        $inner->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    })
                    ->limit(200)
                    ->pluck('id')
                    ->all();
                if ($customerIds !== []) {
                    $bookingIds = array_values(array_unique(array_merge(
                        $bookingIds,
                        DB::table('bookings')->whereIn('customer_id', $customerIds)->limit(200)->pluck('id')->map(fn ($id) => (string) $id)->all()
                    )));
                }
            }
            if ($bookingIds !== []) {
                $query->orWhere(function (Builder $inner) use ($bookingIds) {
                    $inner->where('entity_type', 'booking')->whereIn('entity_id', $bookingIds);
                });
            }
        }
    }

    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'oldest' => $query->orderBy('first_detected_at')->orderBy('id'),
            'newest' => $query->orderByDesc('first_detected_at')->orderByDesc('id'),
            'recent' => $query->orderByDesc('last_detected_at')->orderByDesc('id'),
            'title' => $query->orderBy('title')->orderBy('first_detected_at'),
            'rule' => $query->orderBy('rule_key')->orderBy('first_detected_at'),
            default => $query
                ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
                ->orderBy('first_detected_at')
                ->orderBy('id'),
        };
    }

    /**
     * @return array{open: int, areas: array<string, int>}
     */
    private function summary(Builder $visible): array
    {
        $open = (clone $visible)->currentlyOpen();
        $areas = [];
        foreach (self::AREAS as $area => $types) {
            $areas[$area] = (clone $open)->whereIn('entity_type', $types)->count();
        }

        return [
            'open' => (clone $open)->count(),
            'areas' => $areas,
        ];
    }

    /**
     * @param  array{status: string, severity: string, area: string, rule: string, owner: string, age: string, q: string, sort: string, per_page: int}  $filters
     * @return array<string, int|string>
     */
    private function queryParams(array $filters): array
    {
        return array_filter([
            'status' => $filters['status'] !== 'open' ? $filters['status'] : null,
            'severity' => $filters['severity'] !== '' ? $filters['severity'] : null,
            'area' => $filters['area'] !== '' ? $filters['area'] : null,
            'rule' => $filters['rule'] !== '' ? $filters['rule'] : null,
            'owner' => $filters['owner'] !== '' ? $filters['owner'] : null,
            'age' => $filters['age'] !== '' ? $filters['age'] : null,
            'q' => $filters['q'] !== '' ? $filters['q'] : null,
            'sort' => $filters['sort'] !== 'severity' ? $filters['sort'] : null,
            'per_page' => $filters['per_page'] !== 25 ? $filters['per_page'] : null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @param  array{status: string, severity: string, area: string, rule: string, owner: string, age: string, q: string, sort: string, per_page: int}  $filters
     */
    private function activeFilterCount(array $filters): int
    {
        return collect([
            $filters['status'] !== 'open',
            $filters['severity'] !== '',
            $filters['area'] !== '',
            $filters['rule'] !== '',
            $filters['owner'] !== '',
            $filters['age'] !== '',
            $filters['q'] !== '',
        ])->filter()->count();
    }
}
