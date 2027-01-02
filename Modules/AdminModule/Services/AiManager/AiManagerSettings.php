<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;

class AiManagerSettings
{
    public const CACHE_KEY = 'ai_manager_settings_v1';

    /** @var list<string> */
    public const TABS = ['general', 'assistant', 'actions', 'notifications', 'escalation', 'rules', 'model', 'kb'];

    public static function apply(): void
    {
        $stored = self::stored();
        foreach ($stored['settings'] as $key => $value) {
            self::applyKey((string) $key, $value);
        }

        $rules = config('ai_manager.rules', []);
        foreach ($stored['rules'] as $ruleKey => $row) {
            if (! isset($rules[$ruleKey]) || ! is_array($rules[$ruleKey])) {
                continue;
            }
            if ($row['enabled'] !== null) {
                $rules[$ruleKey]['enabled'] = (bool) $row['enabled'];
            }
            if (! empty($row['severity_override'])) {
                $rules[$ruleKey]['severity'] = (string) $row['severity_override'];
            }
            $thresholds = is_array($row['threshold_json'] ?? null) ? $row['threshold_json'] : [];
            foreach ($thresholds as $field => $value) {
                $rules[$ruleKey][$field] = $value;
            }
            $rules[$ruleKey]['notify_owner'] = (bool) ($row['notify_owner'] ?? true);
            $rules[$ruleKey]['notify_team_lead'] = (bool) ($row['notify_team_lead'] ?? false);
            if ($row['escalate_after_minutes'] !== null) {
                $rules[$ruleKey]['escalate_after_minutes'] = (int) $row['escalate_after_minutes'];
            }
        }
        config(['ai_manager.rules' => $rules]);

        if (array_key_exists('assistant_enabled', $stored['settings'])) {
            config(['admin_assistant.enabled' => (bool) $stored['settings']['assistant_enabled']]);
        }
        if (! empty($stored['settings']['model.model'])) {
            config(['admin_assistant.gemini_model' => (string) $stored['settings']['model.model']]);
        }
        if (isset($stored['settings']['model.max_tool_rounds'])) {
            config(['admin_assistant.max_tool_rounds' => (int) $stored['settings']['model.max_tool_rounds']]);
        }
        if (isset($stored['settings']['model.max_output_tokens'])) {
            config(['admin_assistant.max_output_tokens' => (int) $stored['settings']['model.max_output_tokens']]);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::apply();
        $map = [
            'enabled' => 'ai_manager.enabled',
            'assistant_enabled' => 'ai_manager.assistant_enabled',
            'timezone' => 'ai_manager.timezone',
        ];

        return config($map[$key] ?? 'ai_manager.'.$key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $fresh = include config_path('ai_manager.php');

        return is_array($fresh) ? $fresh : [];
    }

    public static function defaultValue(string $key): mixed
    {
        $defaults = self::defaults();
        if ($key === 'enabled' || $key === 'assistant_enabled' || $key === 'timezone') {
            return $defaults[$key] ?? null;
        }

        return data_get($defaults, $key);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function save(array $values, ?string $userId): void
    {
        if (! Schema::hasTable('ai_manager_settings')) {
            return;
        }

        foreach ($values as $key => $value) {
            $key = (string) $key;
            $old = self::currentStored($key);
            $encoded = json_encode($value);
            DB::table('ai_manager_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $encoded,
                    'updated_by' => $userId,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
            self::audit($userId, 'setting', $key, $old, $value);
        }

        self::forget();
        self::apply();
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     */
    public static function saveRules(array $rows, ?string $userId, bool $dismissDisabled = false): void
    {
        if (! Schema::hasTable('ai_manager_rule_settings')) {
            return;
        }

        foreach ($rows as $ruleKey => $row) {
            $ruleKey = (string) $ruleKey;
            $existing = DB::table('ai_manager_rule_settings')->where('rule_key', $ruleKey)->first();
            $old = $existing ? (array) $existing : null;
            $payload = [
                'enabled' => array_key_exists('enabled', $row) ? (int) (bool) $row['enabled'] : ($existing->enabled ?? null),
                'severity_override' => $row['severity_override'] ?? ($existing->severity_override ?? null),
                'threshold_json' => json_encode($row['threshold_json'] ?? (isset($existing->threshold_json) ? json_decode((string) $existing->threshold_json, true) : null)),
                'notify_owner' => array_key_exists('notify_owner', $row) ? (int) (bool) $row['notify_owner'] : (int) ($existing->notify_owner ?? 1),
                'notify_team_lead' => array_key_exists('notify_team_lead', $row) ? (int) (bool) $row['notify_team_lead'] : (int) ($existing->notify_team_lead ?? 0),
                'escalate_after_minutes' => array_key_exists('escalate_after_minutes', $row) ? $row['escalate_after_minutes'] : ($existing->escalate_after_minutes ?? null),
                'updated_by' => $userId,
                'updated_at' => now(),
                'created_at' => $existing->created_at ?? now(),
            ];
            DB::table('ai_manager_rule_settings')->updateOrInsert(['rule_key' => $ruleKey], $payload);
            self::audit($userId, 'rule', $ruleKey, $old, $payload);

            $wasEnabled = $existing ? (bool) $existing->enabled : (bool) ((config('ai_manager.rules')[$ruleKey]['enabled'] ?? true));
            if ($dismissDisabled && $wasEnabled && empty($payload['enabled'])) {
                self::dismissRule($ruleKey);
            }
        }

        self::forget();
        self::apply();
    }

    public static function reset(string $tab, ?string $userId, ?string $field = null): void
    {
        if ($tab === 'rules') {
            if ($field) {
                DB::table('ai_manager_rule_settings')->where('rule_key', $field)->delete();
                self::audit($userId, 'reset', $field, null, 'default');
            } elseif (Schema::hasTable('ai_manager_rule_settings')) {
                DB::table('ai_manager_rule_settings')->delete();
                self::audit($userId, 'reset', 'rules', null, 'default');
            }
            self::forget();
            self::apply();

            return;
        }

        $keys = self::tabKeys($tab);
        if ($field) {
            $keys = in_array($field, $keys, true) ? [$field] : [];
        }
        if ($keys !== [] && Schema::hasTable('ai_manager_settings')) {
            DB::table('ai_manager_settings')->whereIn('key', $keys)->delete();
            foreach ($keys as $key) {
                self::audit($userId, 'reset', $key, null, 'default');
            }
        }
        self::forget();
        self::apply();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function history(int $limit = 40): array
    {
        if (! Schema::hasTable('ai_manager_settings_audit')) {
            return [];
        }

        return DB::table('ai_manager_settings_audit')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function tabKeys(string $tab): array
    {
        return match ($tab) {
            'general' => ['enabled', 'assistant_enabled', 'timezone', 'audit.fast_minutes', 'audit.standard_minutes', 'audit.deep_at'],
            'assistant' => ['assistant_enabled', 'assistant.roles', 'assistant.scope', 'assistant.disabled_user_ids', 'assistant.tools'],
            'actions' => ['actions.enabled', 'actions.confirm_minutes', 'actions.allowed', 'actions.roles'],
            'notifications' => [
                'notifications.bell', 'notifications.fcm', 'notifications.working_hours_start', 'notifications.working_hours_end',
                'notifications.weekdays', 'notifications.holidays', 'notifications.outside_hours', 'notifications.max_per_hour',
                'notifications.min_severity', 'notifications.hold_presence', 'notifications.renotify', 'notifications.renotify_hours',
                'digest.employee_enabled', 'digest.leaders_enabled', 'digest.super_admin_enabled', 'digest.employee_at', 'digest.leaders_at',
                'digest.daily_work_enabled', 'digest.daily_work_at',
            ],
            'escalation' => [
                'escalation.enabled', 'escalation.chain', 'escalation.critical_minutes', 'escalation.high_minutes',
                'escalation.super_admin_hours', 'escalation.triage', 'escalation.triage_user_ids', 'escalation.team_lead_by_user',
            ],
            'model' => [
                'model.provider', 'model.model', 'model.max_tool_rounds', 'model.max_output_tokens',
                'model.daily_token_budget', 'digest.use_ai',
            ],
            default => [],
        };
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{settings: array<string, mixed>, rules: array<string, array<string, mixed>>}
     */
    private static function stored(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 60, function () {
                $settings = [];
                $rules = [];
                if (Schema::hasTable('ai_manager_settings')) {
                    foreach (DB::table('ai_manager_settings')->get() as $row) {
                        $settings[(string) $row->key] = json_decode((string) $row->value, true);
                    }
                }
                if (Schema::hasTable('ai_manager_rule_settings')) {
                    foreach (DB::table('ai_manager_rule_settings')->get() as $row) {
                        $rules[(string) $row->rule_key] = [
                            'enabled' => $row->enabled,
                            'severity_override' => $row->severity_override,
                            'threshold_json' => json_decode((string) $row->threshold_json, true),
                            'notify_owner' => $row->notify_owner,
                            'notify_team_lead' => $row->notify_team_lead,
                            'escalate_after_minutes' => $row->escalate_after_minutes,
                        ];
                    }
                }

                return ['settings' => $settings, 'rules' => $rules];
            });
        } catch (\Throwable) {
            return ['settings' => [], 'rules' => []];
        }
    }

    private static function applyKey(string $key, mixed $value): void
    {
        if ($key === 'enabled') {
            config(['ai_manager.enabled' => (bool) $value]);

            return;
        }
        if ($key === 'assistant_enabled') {
            config(['ai_manager.assistant_enabled' => (bool) $value, 'admin_assistant.enabled' => (bool) $value]);

            return;
        }
        if ($key === 'timezone') {
            config(['ai_manager.timezone' => (string) $value]);

            return;
        }

        config(['ai_manager.'.$key => $value]);
    }

    private static function currentStored(string $key): mixed
    {
        if (! Schema::hasTable('ai_manager_settings')) {
            return self::defaultValue($key);
        }
        $row = DB::table('ai_manager_settings')->where('key', $key)->first();
        if (! $row) {
            return self::defaultValue($key);
        }

        return json_decode((string) $row->value, true);
    }

    private static function audit(?string $userId, string $scope, string $key, mixed $old, mixed $new): void
    {
        if (! Schema::hasTable('ai_manager_settings_audit')) {
            return;
        }
        if (json_encode($old) === json_encode($new)) {
            return;
        }
        DB::table('ai_manager_settings_audit')->insert([
            'user_id' => $userId,
            'scope' => $scope,
            'item_key' => $key,
            'old_value' => json_encode($old),
            'new_value' => json_encode($new),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private static function dismissRule(string $ruleKey): void
    {
        if (! Schema::hasTable('ai_manager_findings')) {
            return;
        }
        AiManagerFinding::query()
            ->where('rule_key', $ruleKey)
            ->whereIn('status', ['open', 'snoozed'])
            ->update([
                'status' => 'dismissed',
                'dismiss_reason' => 'rule disabled',
                'snoozed_until' => null,
                'updated_at' => now(),
            ]);
    }
}
