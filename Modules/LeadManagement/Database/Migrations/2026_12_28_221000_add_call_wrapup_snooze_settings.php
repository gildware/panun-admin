<?php

use Illuminate\Database\Migrations\Migration;
use Modules\BusinessSettingsModule\Entities\BusinessSettings;
use Modules\LeadManagement\Services\CallWrapupService;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            CallWrapupService::LOCK_SNOOZE_MINUTES_KEY => CallWrapupService::LOCK_SNOOZE_MINUTES,
            CallWrapupService::LOCK_SNOOZE_CONCURRENT_KEY => CallWrapupService::LOCK_SNOOZE_CONCURRENT_DEFAULT,
        ];

        foreach ($defaults as $key => $value) {
            BusinessSettings::query()->firstOrCreate(
                [
                    'key_name' => $key,
                    'settings_type' => CallWrapupService::LOCK_SNOOZE_SETTINGS_TYPE,
                ],
                [
                    'live_values' => $value,
                    'test_values' => $value,
                    'mode' => 'live',
                    'is_active' => 1,
                ]
            );
        }
    }

    public function down(): void
    {
        BusinessSettings::query()
            ->where('settings_type', CallWrapupService::LOCK_SNOOZE_SETTINGS_TYPE)
            ->whereIn('key_name', [
                CallWrapupService::LOCK_SNOOZE_MINUTES_KEY,
                CallWrapupService::LOCK_SNOOZE_CONCURRENT_KEY,
            ])
            ->delete();
    }
};
