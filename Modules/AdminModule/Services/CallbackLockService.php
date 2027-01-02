<?php

namespace Modules\AdminModule\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\UserManagement\Entities\User;

class CallbackLockService
{
    public const LOCK_SNOOZE_MINUTES = 5;

    public const LOCK_SNOOZE_LIMIT = 1;

    public function __construct(
        private readonly CallWrapupService $wrapup,
    ) {}

    public function pendingLockFor(?User $user): ?SuperfoneCall
    {
        if (! $user || ! $this->tablesReady()) {
            return null;
        }

        if ($this->wrapup->tablesReady() && $this->wrapup->pendingLockFor($user)) {
            return null;
        }

        $call = $this->oldestAwaitingFor($user);
        if (! $call) {
            return null;
        }

        if ($this->lockSnoozeIsHiddenFor($user, (int) $call->id)) {
            return null;
        }

        return $call;
    }

    public function oldestAwaitingFor(User $user): ?SuperfoneCall
    {
        if (! $this->tablesReady()) {
            return null;
        }

        $query = SuperfoneCall::query()
            ->awaitingCallback()
            ->where(function ($owner) use ($user) {
                $owner->where('employee_user_id', (string) $user->id);
                if ($this->userOwnsUnassignedQueue($user)) {
                    $owner->orWhereNull('employee_user_id')
                        ->orWhere('employee_user_id', '');
                }
            })
            ->orderByRaw('COALESCE(started_at, created_at)')
            ->orderBy('id');

        if (Schema::hasColumn('superfone_calls', 'wrapup_required_at')) {
            $query->where(function ($wrapped) {
                $wrapped->whereNull('wrapup_required_at')
                    ->orWhereNotNull('wrapup_completed_at');
            });
        }

        return $query->first();
    }

    public function requestAllowedDuringLock(Request $request, SuperfoneCall $call): bool
    {
        if ($request->routeIs(
            'admin.auth.logout',
            'admin.ai.improvise-text',
            'admin.dashboard.phone-lookup',
            'admin.dashboard.phone-suggest',
            'admin.callback-lock.pending',
            'admin.callback-lock.modal',
            'admin.callback-lock.snooze',
            'admin.callback-lock.resume',
            'admin.calls.index',
            'admin.calls.show',
            'admin.calls.contact',
            'admin.calls.recording',
            'admin.calls.recording.download',
            'admin.calls.wrap-up',
            'admin.calls.wrap-up.show',
            'admin.calls.wrap-up.store',
            'admin.calls.wrap-up.pending',
            'admin.calls.wrap-up.modal',
            'admin.calls.wrap-up.whatsapp-templates',
            'admin.calls.wrap-up.whatsapp-draft',
            'admin.staff-presence.heartbeat',
        )) {
            if ($request->routeIs('admin.calls.show', 'admin.calls.contact', 'admin.calls.recording', 'admin.calls.recording.download')) {
                $routeCall = $request->route('call');
                $routeId = is_object($routeCall) ? (int) ($routeCall->id ?? 0) : (int) $routeCall;

                return $routeId === 0 || $routeId === (int) $call->id;
            }

            return true;
        }

        return false;
    }

    public function snoozeLockFor(User $user, int $callId): int
    {
        $record = $this->lockSnoozeRecord($user, $callId);
        if ($record['count'] >= self::LOCK_SNOOZE_LIMIT) {
            return 0;
        }

        Cache::put($this->lockSnoozeKey($user, $callId), [
            'until' => now()->addMinutes(self::LOCK_SNOOZE_MINUTES)->getTimestamp(),
            'count' => $record['count'] + 1,
            'open' => false,
        ], now()->addHours(12));

        return self::LOCK_SNOOZE_MINUTES * 60;
    }

    public function openLockSnoozeFor(User $user, int $callId): void
    {
        $record = $this->lockSnoozeRecord($user, $callId);
        Cache::put($this->lockSnoozeKey($user, $callId), [
            'until' => $record['until'],
            'count' => $record['count'],
            'open' => true,
        ], now()->addHours(12));
    }

    public function canSnoozeLockFor(User $user, int $callId): bool
    {
        return $this->lockSnoozeCountFor($user, $callId) < self::LOCK_SNOOZE_LIMIT;
    }

    public function lockSnoozeCountFor(User $user, int $callId): int
    {
        return $this->lockSnoozeRecord($user, $callId)['count'];
    }

    public function lockSnoozeRemainingFor(User $user, int $callId): int
    {
        $record = $this->lockSnoozeRecord($user, $callId);
        if ($record['until'] <= now()->getTimestamp()) {
            return 0;
        }

        return $record['until'] - now()->getTimestamp();
    }

    /**
     * @return array{key: string, until: int, remaining: int, count: int, title: string}|null
     */
    public function lockSnoozeStateFor(User $user): ?array
    {
        $call = $this->oldestAwaitingFor($user);
        if (! $call) {
            return null;
        }
        $remaining = $this->lockSnoozeRemainingFor($user, (int) $call->id);
        if ($remaining <= 0 || ! $this->lockSnoozeIsHiddenFor($user, (int) $call->id)) {
            return null;
        }

        return [
            'key' => 'call:'.$call->id,
            'until' => now()->getTimestamp() + $remaining,
            'remaining' => $remaining,
            'count' => $this->lockSnoozeCountFor($user, (int) $call->id),
            'title' => (string) ($call->customer_phone ?: $call->customer_phone_digits ?: 'Missed call'),
        ];
    }

    public function tablesReady(): bool
    {
        return Schema::hasTable('superfone_calls');
    }

    private function userOwnsUnassignedQueue(User $user): bool
    {
        if ((string) ($user->user_type ?? '') === 'super-admin') {
            return true;
        }

        return function_exists('is_team_lead') && is_team_lead($user);
    }

    private function lockSnoozeIsHiddenFor(User $user, int $callId): bool
    {
        $record = $this->lockSnoozeRecord($user, $callId);

        return $record['until'] > now()->getTimestamp() && ! $record['open'];
    }

    /**
     * @return array{until: int, count: int, open: bool}
     */
    private function lockSnoozeRecord(User $user, int $callId): array
    {
        $raw = Cache::get($this->lockSnoozeKey($user, $callId));
        if (! is_array($raw)) {
            return ['until' => 0, 'count' => 0, 'open' => false];
        }

        return [
            'until' => (int) ($raw['until'] ?? 0),
            'count' => max(0, (int) ($raw['count'] ?? 0)),
            'open' => (bool) ($raw['open'] ?? false),
        ];
    }

    private function lockSnoozeKey(User $user, int $callId): string
    {
        return 'callback.lock-snooze.'.(string) $user->id.'.'.$callId;
    }
}
