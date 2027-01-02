<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\AdminInboxNotificationService;
use Modules\AdminModule\Services\EmployeeShiftService;
use Modules\LeadManagement\Entities\SuperfoneApiLog;
use Modules\UserManagement\Entities\User;

class SuperfoneWebhookReconcileService
{
    public const SILENCE_MINUTES = 20;

    public function __construct(
        private readonly SuperfoneCallService $calls,
        private readonly SuperfoneApiLogger $logs,
        private readonly EmployeeShiftService $shifts,
        private readonly AdminInboxNotificationService $inbox,
    ) {}

    /**
     * Superfone has no CDR list API. Replay failed webhook logs, then alert
     * if no webhook arrived during shift hours.
     *
     * @return array{replayed: int, failed: int, silenced: bool}
     */
    public function run(int $limit = 100): array
    {
        $replay = $this->replayFailed($limit);
        $silenced = $this->alertIfSilentDuringShift();

        return [
            'replayed' => $replay['replayed'],
            'failed' => $replay['failed'],
            'silenced' => $silenced,
        ];
    }

    /**
     * @return array{replayed: int, failed: int}
     */
    public function replayFailed(int $limit = 100): array
    {
        if (! Schema::hasTable('superfone_api_logs')) {
            return ['replayed' => 0, 'failed' => 0];
        }

        $replayed = 0;
        $failed = 0;
        $rows = SuperfoneApiLog::query()
            ->where('kind', 'webhook')
            ->where('result', 'failed')
            ->whereNotNull('payload')
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        foreach ($rows as $row) {
            $payload = is_array($row->payload) ? $row->payload : [];
            if ($payload === [] || isset($payload['note'])) {
                $row->result = 'replay_skipped';
                $row->message = 'Payload missing or omitted; cannot replay.';
                $row->save();
                continue;
            }

            try {
                $call = $this->calls->receive($payload);
                $row->result = 'replayed';
                $row->message = $call ? 'Replayed from failed webhook log.' : 'Replay ignored event or missing call id.';
                $row->save();
                $this->logs->write([
                    'direction' => 'inbound',
                    'kind' => 'webhook',
                    'event' => $row->event,
                    'cdr_uuid' => $call?->cdr_uuid ?: $row->cdr_uuid,
                    'method' => 'REPLAY',
                    'url' => '/webhooks/superfone/calls',
                    'http_status' => 200,
                    'result' => $call ? 'received' : 'ignored',
                    'message' => 'Replayed failed webhook log #'.$row->id,
                    'payload' => $payload,
                ]);
                $replayed++;
            } catch (\Throwable $exception) {
                $failed++;
                $row->message = 'Replay failed: '.$exception->getMessage();
                $row->save();
                Log::warning('Superfone webhook replay failed', [
                    'log_id' => $row->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return ['replayed' => $replayed, 'failed' => $failed];
    }

    public function alertIfSilentDuringShift(): bool
    {
        if (! Schema::hasTable('superfone_api_logs')) {
            return false;
        }

        $tz = EmployeeShiftService::TIMEZONE;
        $now = now($tz);
        $settings = $this->shifts->settings();
        $start = (string) ($settings->default_shift_start ?: '09:00');
        $end = (string) ($settings->default_shift_end ?: '18:00');
        $startAt = Carbon::parse($now->toDateString().' '.$start, $tz);
        $endAt = Carbon::parse($now->toDateString().' '.$end, $tz);
        if ($now->lt($startAt) || $now->gt($endAt)) {
            return false;
        }

        $last = SuperfoneApiLog::query()
            ->where('kind', 'webhook')
            ->whereIn('result', ['received', 'ignored', 'empty', 'replayed'])
            ->orderByDesc('id')
            ->first();

        $lastAt = $last?->created_at ? Carbon::parse($last->created_at)->timezone($tz) : null;
        $silentSince = $lastAt && $lastAt->gt($startAt) ? $lastAt : $startAt;
        if ($silentSince->diffInMinutes($now) < self::SILENCE_MINUTES) {
            return false;
        }

        $cacheKey = 'superfone.webhook.silence.'.$now->toDateString().'.'.$silentSince->format('Hi');
        if (Cache::has($cacheKey)) {
            return true;
        }
        Cache::put($cacheKey, 1, $now->copy()->endOfDay());

        $title = 'No Superfone webhook during shift';
        $body = 'No Superfone call event has arrived since '.$silentSince->format('h:i A').'. Check the Superfone webhook and Calls API logs.';
        $url = route('admin.calls.api-logs');

        $admins = User::query()
            ->where('user_type', 'super-admin')
            ->where('is_active', 1)
            ->get();
        foreach ($admins as $admin) {
            $this->inbox->notifyUser(
                (string) $admin->id,
                'superfone_webhook_silence',
                $title,
                $body,
                $url,
                'superfone_api_log',
                $last ? (string) $last->id : null,
            );
        }

        Log::warning($title, ['silent_since' => $silentSince->toDateTimeString()]);

        return true;
    }
}
