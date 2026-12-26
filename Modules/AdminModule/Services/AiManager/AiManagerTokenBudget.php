<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AiManagerTokenBudget
{
    public function usedToday(): int
    {
        if (! Schema::hasTable('ai_manager_llm_usage')) {
            return 0;
        }

        return (int) DB::table('ai_manager_llm_usage')
            ->where('usage_date', AiManagerClock::today())
            ->sum('tokens');
    }

    public function budget(): int
    {
        return max(0, (int) config('ai_manager.model.daily_token_budget', 200000));
    }

    public function ratio(): float
    {
        $budget = $this->budget();
        if ($budget <= 0) {
            return 0;
        }

        return $this->usedToday() / $budget;
    }

    public function exhausted(): bool
    {
        $budget = $this->budget();

        return $budget > 0 && $this->usedToday() >= $budget;
    }

    public function warning(): bool
    {
        return $this->ratio() >= 0.8;
    }

    public function record(string $source, int $tokens, ?string $userId = null): void
    {
        $tokens = max(0, $tokens);
        if ($tokens === 0 || ! Schema::hasTable('ai_manager_llm_usage')) {
            return;
        }

        DB::table('ai_manager_llm_usage')->insert([
            'usage_date' => AiManagerClock::today(),
            'source' => $source,
            'tokens' => $tokens,
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($this->warning()) {
            Log::channel('ai_manager')->warning('AI Manager token budget is high', [
                'used' => $this->usedToday(),
                'budget' => $this->budget(),
            ]);
        }
    }

    public static function estimate(string $text): int
    {
        return max(1, (int) ceil(mb_strlen($text) / 4));
    }
}
