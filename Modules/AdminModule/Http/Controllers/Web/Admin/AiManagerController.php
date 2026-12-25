<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AiManager\AiManagerAuditService;
use Modules\UserManagement\Entities\User;

class AiManagerController extends Controller
{
    private const AREAS = [
        'lead' => ['lead'],
        'booking' => ['booking', 'booking_followup'],
        'call' => ['call'],
        'provider' => ['provider'],
        'whatsapp' => ['whatsapp_booking'],
    ];

    private const SORTS = ['severity', 'oldest', 'newest', 'recent', 'title', 'rule'];

    private const STATUSES = ['open', 'resolved', 'all'];

    private const SEVERITIES = ['urgent', 'critical', 'high', 'medium', 'low'];

    private const AGES = ['hour', 'today', 'day', 'week', 'older_day', 'older_week'];

    private const PER_PAGE = [10, 25, 50];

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
            'isSuper' => $isSuper,
            'filters' => $filters,
            'summary' => $summary,
            'rules' => $rules,
            'employees' => $employees,
            'areas' => array_keys(self::AREAS),
            'activeFilterCount' => $this->activeFilterCount($filters),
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

    private function visibleQuery(User $user, bool $isSuper): Builder
    {
        return AiManagerFinding::query()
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
        if ($filters['status'] !== 'all') {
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
            $query->where(function (Builder $inner) use ($like) {
                $inner->where('title', 'like', $like)
                    ->orWhere('problem', 'like', $like)
                    ->orWhere('entity_id', 'like', $like)
                    ->orWhere('rule_key', 'like', $like);
            });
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
        $open = (clone $visible)->where('status', 'open');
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
