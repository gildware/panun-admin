<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerDigest;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Entities\UserNotification;
use Modules\AdminModule\Services\AdminInboxNotificationService;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;

class AiManagerNotifier
{
    public function __construct(
        private readonly AdminInboxNotificationService $inbox,
        private readonly AiManagerNotifyPolicy $policy,
        private readonly AiManagerStaff $staff,
    ) {}

    public function notifyFinding(AiManagerFinding $finding, ?string $previousSeverity = null, bool $retryDeferred = false): void
    {
        if (! $finding->isCurrentlyOpen()) {
            return;
        }
        if (! config('ai_manager.notifications.bell', true) && ! config('ai_manager.notifications.fcm', true)) {
            return;
        }
        $rule = (array) (config('ai_manager.rules')[$finding->rule_key] ?? []);
        if (array_key_exists('notify_owner', $rule) && ! $rule['notify_owner'] && $finding->owner_user_id) {
            return;
        }

        $bumped = AiManagerSeverity::bumped($finding->notified_severity ?: $previousSeverity, (string) $finding->severity);
        if ($finding->notified_at && ! $bumped) {
            return;
        }
        if ($finding->notify_deferred_at && ! $retryDeferred && ! $bumped) {
            return;
        }

        if ($bumped) {
            $finding->notified_at = null;
            $finding->notify_deferred_at = null;
        }

        $recipients = $this->findingRecipients($finding);
        $sent = 0;
        foreach ($recipients as $recipient) {
            if ($this->deliverFinding($recipient, $finding)) {
                $sent++;
            }
        }

        if ($sent > 0) {
            $finding->notified_at = now();
            $finding->notified_severity = $finding->severity;
            $finding->notify_deferred_at = null;
        } else {
            $finding->notify_deferred_at = $finding->notify_deferred_at ?? now();
        }
        $finding->save();
    }

    public function flushDeferred(): int
    {
        if (! Schema::hasTable('ai_manager_findings')) {
            return 0;
        }

        $sent = 0;
        $rows = AiManagerFinding::query()
            ->currentlyOpen()
            ->whereNull('notified_at')
            ->orderBy('first_detected_at')
            ->limit(300)
            ->get();

        foreach ($rows as $finding) {
            $before = $finding->notified_at;
            $this->notifyFinding($finding, $finding->notified_severity, true);
            if ($before === null && $finding->fresh()?->notified_at) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * @param  iterable<int, User>  $recipients
     */
    public function notifyEscalation(AiManagerFinding $finding, iterable $recipients): int
    {
        $sent = 0;
        $body = $finding->problem.' This issue is still open and has been escalated.';
        foreach ($recipients as $recipient) {
            if ($this->inbox->notifyUser(
                (string) $recipient->id,
                UserNotification::TYPE_AI_MANAGER,
                'Escalated: '.$finding->title,
                $body,
                $finding->visit_url,
                'ai_manager_escalation',
                $finding->id,
            )) {
                $sent++;
            }
        }

        return $sent;
    }

    public function notifyOps(string $ruleKey, string $kind, string $detail): int
    {
        if (! config('ai_manager.notifications.bell', true) && ! config('ai_manager.notifications.fcm', true)) {
            return 0;
        }
        if (! AiManagerClock::isWorkingHours() && (string) config('ai_manager.notifications.outside_hours', 'digest') !== 'send') {
            return 0;
        }

        $title = $kind === 'slow' ? 'AI Manager rule was slow' : 'AI Manager rule failed';
        $referenceId = $ruleKey.':'.$kind.':'.AiManagerClock::today();
        $sent = 0;
        foreach ($this->staff->superAdmins() as $recipient) {
            if ($this->inbox->notifyUser(
                (string) $recipient->id,
                UserNotification::TYPE_AI_MANAGER,
                $title,
                $ruleKey.': '.$detail,
                route('admin.ai-manager.dashboard'),
                'ai_manager_ops',
                $referenceId,
            )) {
                $sent++;
            }
        }

        return $sent;
    }

    public function notifyDigest(User $user, AiManagerDigest $digest, bool $force = false): void
    {
        $referenceId = $force ? $digest->id.':'.now()->timestamp : $digest->id;
        $this->inbox->notifyUser(
            (string) $user->id,
            UserNotification::TYPE_AI_MANAGER,
            $digest->title,
            $digest->summary,
            route('admin.ai-manager.digests.show', $digest->id),
            'ai_manager_digest',
            $referenceId,
        );

        $this->maybeWhatsApp($user, $digest);
    }

    private function deliverFinding(User $recipient, AiManagerFinding $finding): bool
    {
        $decision = $this->policy->decideFromConfig(
            (string) $finding->severity,
            (string) ($recipient->staff_presence_status ?? 'offline'),
            $this->sentLastHour((string) $recipient->id),
        );
        if (! $decision['send']) {
            return false;
        }

        $body = $finding->problem.' '.implode(' ', $finding->fix_steps ?? []);
        $referenceId = $finding->id.':'.$finding->severity;
        $created = $this->inbox->notifyUser(
            (string) $recipient->id,
            UserNotification::TYPE_AI_MANAGER,
            $finding->title,
            $body,
            $finding->visit_url,
            'ai_manager_finding',
            $referenceId,
        );

        if ($created) {
            return true;
        }

        return UserNotification::query()
            ->where('user_id', $recipient->id)
            ->where('type', UserNotification::TYPE_AI_MANAGER)
            ->where('reference_type', 'ai_manager_finding')
            ->where('reference_id', $referenceId)
            ->whereNull('read_at')
            ->exists();
    }

    /**
     * @return list<User>
     */
    private function findingRecipients(AiManagerFinding $finding): array
    {
        $owner = $this->staff->find($finding->owner_user_id);
        if ($owner) {
            return [$owner];
        }

        return $this->staff->triageRecipients()->all();
    }

    private function sentLastHour(string $userId): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->where('type', UserNotification::TYPE_AI_MANAGER)
            ->where('created_at', '>=', now()->subHour())
            ->count();
    }

    private function maybeWhatsApp(User $user, AiManagerDigest $digest): void
    {
        if (! config('ai_manager.digest.whatsapp')) {
            return;
        }

        $template = trim((string) config('ai_manager.digest.whatsapp_template', ''));
        $phone = trim((string) ($user->phone ?? ''));
        if ($template === '' || $phone === '') {
            return;
        }

        try {
            $error = null;
            app(WhatsAppCloudService::class)->sendTemplateMessage(
                $phone,
                $template,
                (string) config('ai_manager.digest.whatsapp_language', 'en'),
                [mb_substr(strip_tags($digest->summary), 0, 900)],
                $error,
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
