<?php

namespace Modules\AdminModule\Services\AiManager;

use Carbon\Carbon;

class AiManagerClock
{
    public static function timezone(): string
    {
        return (string) config('ai_manager.timezone', 'Asia/Kolkata');
    }

    public static function now(): Carbon
    {
        return now(self::timezone());
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    public static function isWorkingHours(?Carbon $at = null): bool
    {
        $at = ($at ? $at->copy() : self::now())->timezone(self::timezone());
        $weekdays = array_map('intval', (array) config('ai_manager.notifications.weekdays', [1, 2, 3, 4, 5, 6, 7]));
        if ($weekdays !== [] && ! in_array((int) $at->isoWeekday(), $weekdays, true)) {
            return false;
        }
        $holidays = (array) config('ai_manager.notifications.holidays', []);
        if (in_array($at->toDateString(), $holidays, true)) {
            return false;
        }
        $start = (string) config('ai_manager.notifications.working_hours_start', '09:00');
        $end = (string) config('ai_manager.notifications.working_hours_end', '20:00');
        $time = $at->format('H:i');

        return $time >= $start && $time < $end;
    }
}
