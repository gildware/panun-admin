<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerDigest;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AiManager\AiManagerFindingService;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\CallWrapupWhatsAppService;
use Modules\UserManagement\Entities\User;

class AiManagerDigestService
{
    public function __construct(
        private readonly AiManagerFindingService $findings,
        private readonly AiManagerDigestWriter $writer,
        private readonly AiManagerNotifier $notifier,
        private readonly AiManagerStaff $staff,
    ) {}

    /**
     * @return array{sent: int, skipped: int, dry_run: bool, previews: list<array<string, mixed>>}
     */
    public function run(string $kind, bool $dryRun = false, bool $force = false, ?string $onlyUserId = null): array
    {
        $kind = $kind === 'leaders' ? 'leaders' : 'employee';
        $sent = 0;
        $skipped = 0;
        $previews = [];

        AiManagerSettings::apply();

        if (! config('ai_manager.enabled') || ! Schema::hasTable('ai_manager_digests')) {
            return ['sent' => 0, 'skipped' => 0, 'dry_run' => $dryRun, 'previews' => []];
        }
        if ($kind === 'employee' && ! config('ai_manager.digest.employee_enabled', true)) {
            return ['sent' => 0, 'skipped' => 0, 'dry_run' => $dryRun, 'previews' => []];
        }

        $recipients = $kind === 'leaders'
            ? $this->staff->leaderDigestRecipients()
            : $this->staff->activeAdmins();

        foreach ($recipients as $user) {
            if ($onlyUserId !== null && $onlyUserId !== '' && (string) $user->id !== $onlyUserId) {
                continue;
            }
            if ($kind === 'leaders' && $user->user_type === 'super-admin' && ! config('ai_manager.digest.super_admin_enabled', true)) {
                $skipped++;
                continue;
            }
            if ($kind === 'leaders' && $user->user_type !== 'super-admin' && ! config('ai_manager.digest.leaders_enabled', true)) {
                $skipped++;
                continue;
            }
            $payload = $kind === 'leaders' ? $this->leaderPayload($user) : $this->employeePayload($user);
            $hasSkipAlert = $kind === 'leaders'
                && (! empty($payload['call_wrapup_skips']['has_alert'])
                    || ! empty($payload['call_whatsapp_skips']['has_alert']));
            if ((int) ($payload['open'] ?? 0) === 0 && ! $hasSkipAlert) {
                $skipped++;
                continue;
            }

            $written = $this->writer->write($kind === 'leaders' ? $this->leaderKind($user) : 'employee', $payload);
            $title = $this->title($kind, $user);
            $previews[] = [
                'user_id' => (string) $user->id,
                'name' => $this->staff->displayName($user),
                'title' => $title,
                'summary' => $written['summary'],
                'used_ai' => $written['used_ai'],
                'open' => $payload['open'],
            ];

            if ($dryRun) {
                $sent++;
                continue;
            }

            $digest = $this->store($user, $kind === 'leaders' ? $this->leaderKind($user) : 'employee', $title, $written, $payload, $force);
            if (! $digest) {
                $skipped++;
                continue;
            }

            $this->notifier->notifyDigest($user, $digest, $force);
            $digest->notified_at = now();
            $digest->save();
            $sent++;
        }

        return ['sent' => $sent, 'skipped' => $skipped, 'dry_run' => $dryRun, 'previews' => $previews];
    }

    public function latestFor(User $user): ?AiManagerDigest
    {
        if (! Schema::hasTable('ai_manager_digests')) {
            return null;
        }

        return AiManagerDigest::query()
            ->where('user_id', $user->id)
            ->whereNotIn('kind', [AiManagerDailyWorkReportService::KIND_TEAM, AiManagerDailyWorkReportService::KIND_EMPLOYEE])
            ->orderByDesc('digest_date')
            ->orderByDesc('created_at')
            ->first();
    }

    public function fromNotification(?string $referenceType, ?string $referenceId): ?AiManagerDigest
    {
        if ($referenceType !== 'ai_manager_digest' || ! is_string($referenceId) || $referenceId === '') {
            return null;
        }
        if (! Schema::hasTable('ai_manager_digests')) {
            return null;
        }

        $digestId = explode(':', $referenceId, 2)[0];

        return $digestId === '' ? null : AiManagerDigest::query()->find($digestId);
    }

    /**
     * @return array<string, mixed>
     */
    public function employeePayload(User $user): array
    {
        $query = $this->findings->visibleOpenQuery($user);
        $rows = (clone $query)
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderBy('first_detected_at')
            ->limit(40)
            ->get();

        return $this->basePayload($rows, (clone $query)->count(), $this->severityCounts($query)) + [
            'recipient' => $this->staff->displayName($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function leaderPayload(User $user): array
    {
        $open = AiManagerFinding::query()->currentlyOpen()->get();
        $employees = [];
        foreach ($open->groupBy(fn (AiManagerFinding $finding) => (string) ($finding->owner_user_id ?: 'unassigned')) as $ownerId => $group) {
            $owner = $ownerId === 'unassigned' ? null : $this->staff->find($ownerId);
            $employees[] = [
                'name' => $this->staff->displayName($owner),
                'open' => $group->count(),
                'critical' => $group->where('severity', 'critical')->count(),
                'high' => $group->where('severity', 'high')->count(),
            ];
        }

        usort($employees, fn (array $a, array $b) => $b['open'] <=> $a['open']);

        $resolved = AiManagerFinding::query()
            ->whereIn('status', ['resolved', 'auto_resolved'])
            ->where('resolved_at', '>=', now()->subDay())
            ->count();
        $opened = AiManagerFinding::query()->where('first_detected_at', '>=', now()->subDay())->count();
        $denom = $resolved + $open->count();

        $sorted = $open->sort(function (AiManagerFinding $left, AiManagerFinding $right) {
            $severity = AiManagerSeverity::rank((string) $right->severity) <=> AiManagerSeverity::rank((string) $left->severity);
            if ($severity !== 0) {
                return $severity;
            }

            return (optional($left->first_detected_at)->timestamp ?? 0) <=> (optional($right->first_detected_at)->timestamp ?? 0);
        })->values();
        $payload = $this->basePayload($sorted->take(40)->values(), $open->count(), [
            'critical' => $open->where('severity', 'critical')->count(),
            'high' => $open->where('severity', 'high')->count(),
            'medium' => $open->where('severity', 'medium')->count(),
            'low' => $open->where('severity', 'low')->count(),
        ]);
        $payload['recipient'] = $this->staff->displayName($user);
        $payload['employees'] = $employees;
        $payload['resolved_24h'] = $resolved;
        $payload['opened_24h'] = $opened;
        $payload['resolution_rate'] = $denom > 0 ? (int) round(($resolved / $denom) * 100) : 0;
        $payload['open_over_24h'] = $open->filter(fn (AiManagerFinding $finding) => $finding->first_detected_at && $finding->first_detected_at->lte(now()->subDay()))->count();
        $payload['oldest_critical'] = $open
            ->where('severity', 'critical')
            ->sortBy('first_detected_at')
            ->take(5)
            ->map(fn (AiManagerFinding $finding) => $this->item($finding))
            ->values()
            ->all();
        $payload['escalated_to_super'] = $open->where('escalation_level', '>=', 2)->count();
        $payload['call_wrapup_skips'] = app(CallWrapupService::class)->auditNotRelevantSkips();
        $payload['call_whatsapp_skips'] = app(CallWrapupWhatsAppService::class)->auditWhatsAppSkips();

        return $payload;
    }

    /**
     * @param  Collection<int, AiManagerFinding>  $rows
     * @return array<string, mixed>
     */
    private function basePayload(Collection $rows, ?int $open = null, ?array $counts = null): array
    {
        $counts = $counts ?? ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        if ($open === null) {
            foreach ($rows as $finding) {
                $severity = (string) $finding->severity;
                if (isset($counts[$severity])) {
                    $counts[$severity]++;
                }
            }
        }

        return [
            'open' => $open ?? $rows->count(),
            'counts' => $counts,
            'oldest' => $rows->take(5)->map(fn (AiManagerFinding $finding) => $this->item($finding))->values()->all(),
            'items' => $rows->take(12)->map(fn (AiManagerFinding $finding) => $this->item($finding))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return array{critical: int, high: int, medium: int, low: int}
     */
    private function severityCounts($query): array
    {
        $counts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        foreach ((clone $query)->selectRaw('severity, COUNT(*) as total')->groupBy('severity')->pluck('total', 'severity') as $severity => $total) {
            if (isset($counts[$severity])) {
                $counts[$severity] = (int) $total;
            }
        }

        return $counts;
    }

    private function item(AiManagerFinding $finding): array
    {
        return [
            'id' => (string) $finding->id,
            'title' => (string) $finding->title,
            'problem' => (string) $finding->problem,
            'severity' => (string) $finding->severity,
            'rule_key' => (string) $finding->rule_key,
            'fix_url' => AiManagerFocus::url((string) $finding->visit_url, (string) ($finding->focus_key ?: AiManagerFocus::forRule((string) $finding->rule_key))),
        ];
    }

    /**
     * @param  array{summary: string, used_ai: bool}  $written
     * @param  array<string, mixed>  $payload
     */
    private function store(User $user, string $kind, string $title, array $written, array $payload, bool $force): ?AiManagerDigest
    {
        $date = AiManagerClock::today();
        $existing = AiManagerDigest::query()
            ->where('user_id', $user->id)
            ->where('kind', $kind)
            ->whereDate('digest_date', $date)
            ->first();

        if ($existing && ! $force) {
            return null;
        }

        $values = [
            'title' => $title,
            'summary' => $written['summary'],
            'payload' => $payload,
            'used_ai' => $written['used_ai'],
            'notified_at' => null,
        ];

        if ($existing) {
            $existing->fill($values);
            $existing->save();

            return $existing;
        }

        return AiManagerDigest::query()->create($values + [
            'user_id' => $user->id,
            'kind' => $kind,
            'digest_date' => $date,
        ]);
    }

    private function title(string $kind, User $user): string
    {
        if ($kind !== 'leaders') {
            return 'Morning digest';
        }

        return $user->user_type === 'super-admin' ? 'Super-admin digest' : 'Team-lead digest';
    }

    private function leaderKind(User $user): string
    {
        return $user->user_type === 'super-admin' ? 'super_admin' : 'team_lead';
    }
}
