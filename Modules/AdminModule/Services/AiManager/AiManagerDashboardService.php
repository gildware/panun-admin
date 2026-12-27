<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\UserManagement\Entities\User;

class AiManagerDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        if (! Schema::hasTable('ai_manager_findings')) {
            return $this->empty();
        }

        $open = DB::table('ai_manager_findings')
            ->whereNotIn('rule_key', AiManagerFinding::RETIRED_RULE_KEYS)
            ->whereNotIn('entity_type', AiManagerFinding::RETIRED_ENTITY_TYPES)
            ->where(function ($q) {
                $q->where('status', 'open')
                    ->orWhere(function ($snoozed) {
                        $snoozed->where('status', 'snoozed')->where('snoozed_until', '<=', now());
                    });
            });

        $byRule = (clone $open)->select('rule_key', DB::raw('count(*) as total'))->groupBy('rule_key')->orderByDesc('total')->get();
        $bySeverity = (clone $open)->select('severity', DB::raw('count(*) as total'))->groupBy('severity')->pluck('total', 'severity');
        $byEmployee = (clone $open)
            ->select('owner_user_id', DB::raw('count(*) as total'))
            ->groupBy('owner_user_id')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $resolved = DB::table('ai_manager_findings')->whereIn('status', ['resolved', 'auto_resolved'])->whereNotNull('resolved_at')->whereNotNull('first_detected_at');
        $meanHours = (float) ((clone $resolved)->selectRaw('AVG(TIMESTAMPDIFF(HOUR, first_detected_at, resolved_at)) as hours')->value('hours') ?? 0);

        $closed = DB::table('ai_manager_findings')
            ->select('status', DB::raw('count(*) as total'))
            ->whereIn('status', ['auto_resolved', 'dismissed', 'resolved'])
            ->groupBy('status')
            ->pluck('total', 'status');

        $gaps = DB::table('ai_manager_findings')
            ->select('rule_key', DB::raw('count(*) as total'))
            ->where('first_detected_at', '>=', now()->subDays(30))
            ->groupBy('rule_key')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        $trend = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $trend[] = [
                'day' => $day,
                'opened' => DB::table('ai_manager_findings')->whereDate('first_detected_at', $day)->count(),
                'closed' => DB::table('ai_manager_findings')->whereDate('resolved_at', $day)->count(),
            ];
        }

        $tuning = DB::table('ai_manager_findings')
            ->select('rule_key', 'dismiss_reason', DB::raw('count(*) as total'))
            ->where('status', 'dismissed')
            ->whereNotNull('dismiss_reason')
            ->where('dismiss_reason', '!=', '')
            ->groupBy('rule_key', 'dismiss_reason')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $names = User::query()->whereIn('id', $byEmployee->pluck('owner_user_id')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return [
            'open' => (clone $open)->count(),
            'by_rule' => $byRule,
            'by_severity' => $bySeverity,
            'by_employee' => $byEmployee->map(function ($row) use ($names) {
                $user = $row->owner_user_id ? $names->get($row->owner_user_id) : null;

                return [
                    'owner_user_id' => $row->owner_user_id,
                    'name' => $user ? trim($user->first_name.' '.$user->last_name) : 'Unassigned',
                    'total' => (int) $row->total,
                ];
            }),
            'mean_hours' => round($meanHours, 1),
            'auto_resolved' => (int) ($closed['auto_resolved'] ?? 0),
            'dismissed' => (int) ($closed['dismissed'] ?? 0),
            'resolved' => (int) ($closed['resolved'] ?? 0),
            'gaps' => $gaps,
            'trend' => $trend,
            'tuning' => $tuning,
            'runs' => Schema::hasTable('ai_manager_runs')
                ? DB::table('ai_manager_runs')->orderByDesc('id')->limit(12)->get()
                : collect(),
            'tokens_today' => app(AiManagerTokenBudget::class)->usedToday(),
            'token_budget' => app(AiManagerTokenBudget::class)->budget(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function empty(): array
    {
        return [
            'open' => 0,
            'by_rule' => collect(),
            'by_severity' => collect(),
            'by_employee' => collect(),
            'mean_hours' => 0,
            'auto_resolved' => 0,
            'dismissed' => 0,
            'resolved' => 0,
            'gaps' => collect(),
            'trend' => [],
            'tuning' => collect(),
            'runs' => collect(),
            'tokens_today' => 0,
            'token_budget' => 0,
        ];
    }
}
