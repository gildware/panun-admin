<?php

namespace Modules\AdminModule\Services\AiManager;

class AiManagerSeverity
{
    public static function rank(string $severity): int
    {
        return match ($severity) {
            'critical' => 4,
            'high' => 3,
            'medium' => 2,
            'low' => 1,
            default => 0,
        };
    }

    public static function atLeast(string $severity, string $minimum): bool
    {
        return self::rank($severity) >= self::rank($minimum);
    }

    public static function bumped(?string $previous, string $current): bool
    {
        if ($previous === null || $previous === '') {
            return false;
        }

        return self::rank($current) > self::rank($previous);
    }
}
