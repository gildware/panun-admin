<?php

namespace Modules\AdminModule\Services;

use Illuminate\Support\Facades\Cache;

class AdminAssistantSessionService
{
    private function cacheKey(string $adminUserId): string
    {
        return 'admin_assistant:'.$adminUserId;
    }

    /**
     * @return list<array{role: string, text: string, at: string}>
     */
    public function messages(string $adminUserId): array
    {
        $stored = Cache::get($this->cacheKey($adminUserId), []);

        return is_array($stored) ? $stored : [];
    }

    public function append(string $adminUserId, string $role, string $text): array
    {
        $messages = $this->messages($adminUserId);
        $messages[] = [
            'role' => $role === 'model' ? 'model' : 'user',
            'text' => mb_substr(trim($text), 0, 12000),
            'at' => now()->toIso8601String(),
        ];

        $limit = (int) config('admin_assistant.context_turn_limit', 16) * 2;
        if (count($messages) > $limit) {
            $messages = array_slice($messages, -$limit);
        }

        Cache::put($this->cacheKey($adminUserId), $messages, now()->addMinutes((int) config('admin_assistant.session_ttl_minutes', 1440)));

        return $messages;
    }

    public function reset(string $adminUserId): void
    {
        Cache::forget($this->cacheKey($adminUserId));
    }

    public function popLast(string $adminUserId): void
    {
        $messages = $this->messages($adminUserId);
        if ($messages === []) {
            return;
        }
        array_pop($messages);
        Cache::put($this->cacheKey($adminUserId), $messages, now()->addMinutes((int) config('admin_assistant.session_ttl_minutes', 1440)));
    }
}
