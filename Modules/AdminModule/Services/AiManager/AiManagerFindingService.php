<?php

namespace Modules\AdminModule\Services\AiManager;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\Assistant\AdminAssistantAccess;
use Modules\BookingModule\Entities\Booking;
use Modules\UserManagement\Entities\User;

class AiManagerFindingService
{
    public function tablesReady(): bool
    {
        return Schema::hasTable('ai_manager_findings');
    }

    public function currentlyOpenQuery(): Builder
    {
        return AiManagerFinding::query()->currentlyOpen();
    }

    public function visibleQuery(User $user): Builder
    {
        $query = AiManagerFinding::query()->excludingRetired();
        if ($user->user_type === 'super-admin' || AdminAssistantAccess::seesTeamFindings($user)) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($user) {
            $inner->where('owner_user_id', $user->id)->orWhereNull('owner_user_id');
        });
    }

    public function visibleOpenQuery(User $user): Builder
    {
        return $this->visibleQuery($user)->currentlyOpen();
    }

    public function openCount(User $user): int
    {
        if (! $this->tablesReady()) {
            return 0;
        }

        return $this->visibleOpenQuery($user)->count();
    }

    /**
     * @return Collection<int, AiManagerFinding>
     */
    public function forRecord(User $user, string $entityType, string $entityId): Collection
    {
        if (! $this->tablesReady() || $entityType === '' || $entityId === '') {
            return collect();
        }

        try {
            app(AiManagerAuditService::class)->recheckRecord($entityType, $entityId);
        } catch (\Throwable $e) {
            report($e);
        }

        $query = $this->visibleOpenQuery($user);
        if ($entityType === 'booking') {
            $followupIds = [];
            if (Schema::hasTable('booking_followups')) {
                $followupIds = DB::table('booking_followups')
                    ->where('booking_id', $entityId)
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->all();
            }

            $query->where(function (Builder $inner) use ($entityId, $followupIds) {
                $inner->where(function (Builder $booking) use ($entityId) {
                    $booking->where('entity_type', 'booking')->where('entity_id', $entityId);
                });
                if ($followupIds !== []) {
                    $inner->orWhere(function (Builder $followup) use ($followupIds) {
                        $followup->where('entity_type', 'booking_followup')->whereIn('entity_id', $followupIds);
                    });
                }
            });
        } else {
            $query->where('entity_type', $entityType)->where('entity_id', $entityId);
        }

        return $query
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderBy('first_detected_at')
            ->get();
    }

    /**
     * @return array{entity_type: string, entity_id: string, findings: Collection<int, AiManagerFinding>}|null
     */
    public function bannerForRequest(?User $user = null): ?array
    {
        $user = $user ?? auth()->user();
        if (! $user instanceof User || ! $this->tablesReady()) {
            return null;
        }

        $record = $this->recordFromPath((string) request()->path());
        if ($record === null) {
            return null;
        }

        return [
            'entity_type' => $record['entity_type'],
            'entity_id' => $record['entity_id'],
            'findings' => $this->forRecord($user, $record['entity_type'], $record['entity_id']),
        ];
    }

    /**
     * @return array{entity_type: string, entity_id: string}|null
     */
    public function recordFromPath(string $path): ?array
    {
        $path = trim($path, '/');

        if (preg_match('#^admin/lead/(\d+)$#', $path, $match)) {
            return ['entity_type' => 'lead', 'entity_id' => $match[1]];
        }
        if (preg_match('#^admin/booking/details/([^/]+)$#', $path, $match)) {
            return ['entity_type' => 'booking', 'entity_id' => $match[1]];
        }
        if (preg_match('#^admin/customer/detail/([^/]+)$#', $path, $match)) {
            return ['entity_type' => 'customer', 'entity_id' => $match[1]];
        }
        if (preg_match('#^admin/provider/details/([^/]+)$#', $path, $match)) {
            return ['entity_type' => 'provider', 'entity_id' => $match[1]];
        }
        if (preg_match('#^admin/provider/onboarding-details/([^/]+)$#', $path, $match)) {
            return ['entity_type' => 'provider', 'entity_id' => $match[1]];
        }

        return null;
    }

    public function canAct(User $user, AiManagerFinding $finding): bool
    {
        if ($user->user_type === 'super-admin' || AdminAssistantAccess::seesTeamFindings($user)) {
            return true;
        }

        $owner = trim((string) $finding->owner_user_id);

        return $owner === '' || $owner === (string) $user->id;
    }

    public function snooze(User $user, AiManagerFinding $finding, string $preset, ?string $until = null): AiManagerFinding
    {
        abort_unless($this->canAct($user, $finding), 403);
        abort_unless($finding->isCurrentlyOpen() || $finding->status === 'snoozed', 422);

        $finding->status = 'snoozed';
        $finding->snoozed_until = $this->snoozeUntil($preset, $until);
        $finding->dismiss_reason = null;
        $finding->save();

        return $finding;
    }

    public function dismiss(User $user, AiManagerFinding $finding, string $reason): AiManagerFinding
    {
        abort_unless($this->canAct($user, $finding), 403);
        abort_unless($finding->isCurrentlyOpen() || in_array($finding->status, ['snoozed', 'open'], true), 422);

        $reason = trim($reason);
        abort_if($reason === '', 422, 'A dismiss reason is required.');

        $finding->status = 'dismissed';
        $finding->dismiss_reason = mb_substr($reason, 0, 500);
        $finding->snoozed_until = null;
        $finding->resolved_at = now();
        $finding->resolved_by = $user->id;
        $finding->save();

        return $finding;
    }

    public function snoozeUntil(string $preset, ?string $until = null): Carbon
    {
        $timezone = (string) config('app.timezone', 'Asia/Kolkata');
        $now = now()->timezone($timezone);

        return match ($preset) {
            'today' => $now->copy()->endOfDay(),
            'date' => $this->parseUntil($until, $timezone),
            default => $now->copy()->addHour(),
        };
    }

    public function focusKey(AiManagerFinding $finding): string
    {
        return AiManagerFocus::forRule((string) $finding->rule_key, $finding->focus_key);
    }

    public function fixUrl(AiManagerFinding $finding): string
    {
        return $this->withIssueParam(
            AiManagerFocus::url((string) $finding->visit_url, $this->focusKey($finding)),
            (string) $finding->id
        );
    }

    public function withIssueParam(string $url, string $findingId): string
    {
        $findingId = trim($findingId);
        if ($url === '' || $findingId === '') {
            return $url;
        }

        $parts = parse_url($url);
        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        $query['ai_issue'] = $findingId;

        $built = '';
        if (! empty($parts['scheme']) && ! empty($parts['host'])) {
            $built .= $parts['scheme'].'://'.$parts['host'];
            if (! empty($parts['port'])) {
                $built .= ':'.$parts['port'];
            }
        }
        $built .= $parts['path'] ?? '';
        $built .= '?'.http_build_query($query);
        if (! empty($parts['fragment'])) {
            $built .= '#'.$parts['fragment'];
        }

        return $built;
    }

    /**
     * @return array{finding: AiManagerFinding, detail: array<string, mixed>}|null
     */
    public function guideForRequest(?User $user = null): ?array
    {
        $user = $user ?? auth()->user();
        $findingId = trim((string) request()->query('ai_issue', ''));
        if (! $user instanceof User || $findingId === '' || ! $this->tablesReady()) {
            return null;
        }

        $finding = $this->visibleQuery($user)->whereKey($findingId)->first();
        if (! $finding instanceof AiManagerFinding) {
            return null;
        }

        return [
            'finding' => $finding,
            'detail' => app(AiManagerIssuePresenter::class)->present($finding),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AiManagerFinding $finding): array
    {
        $focus = $this->focusKey($finding);

        return [
            'id' => $finding->id,
            'title' => $finding->title,
            'severity' => $finding->severity,
            'problem' => $finding->problem,
            'steps' => $finding->fix_steps ?? [],
            'label' => 'Fix',
            'url' => $this->fixUrl($finding),
            'visit_label' => $finding->visit_label ?: 'Visit page',
            'visit_url' => $finding->visit_url,
            'focus' => $focus,
            'status' => $finding->status,
            'can_act' => auth()->user() instanceof User ? $this->canAct(auth()->user(), $finding) : false,
        ];
    }

    private function parseUntil(?string $until, string $timezone): Carbon
    {
        abort_if(trim((string) $until) === '', 422, 'Choose a snooze date.');

        $parsed = Carbon::parse($until, $timezone);
        abort_if($parsed->lte(now()), 422, 'Snooze until must be in the future.');

        return $parsed;
    }
}
