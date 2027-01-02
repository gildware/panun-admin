<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use App\Support\AdminSettingsRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\AdminModule\Services\AiManager\AiManagerAuditService;
use Modules\AdminModule\Services\AiManager\AiManagerSettings;
use Modules\AdminModule\Services\Assistant\AdminKnowledgeService;
use Modules\UserManagement\Entities\User;

class AiManagerSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $this->authorizeSettings();
        AiManagerSettings::apply();
        $this->seedKb();

        $tab = (string) $request->query('tab', 'general');
        if (! in_array($tab, AiManagerSettings::TABS, true)) {
            $tab = 'general';
        }

        $sections = AdminSettingsRegistry::visibleSections();

        return view('adminmodule::settings.ai-manager', [
            'tab' => $tab,
            'tabs' => AiManagerSettings::TABS,
            'settingsSections' => $sections,
            'activeSettingsSectionKey' => 'integrations',
            'rules' => config('ai_manager.rules', []),
            'ruleRows' => $this->ruleRows(),
            'history' => AiManagerSettings::history(),
            'employees' => User::query()->whereIn('user_type', ['super-admin', 'admin-employee'])->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'user_type']),
            'articles' => $this->articles(),
            'neverAllowed' => [
                'Cancel or complete a booking or lead',
                'Take payments, refunds, or settlements',
                'Delete records',
                'Approve a provider',
                'Send messages to customers',
            ],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->authorizeSettings();
        $tab = (string) $request->input('tab', 'general');
        $userId = (string) auth()->id();

        if ($tab === 'rules') {
            $this->saveRules($request, $userId);

            return redirect()->route('admin.ai-manager.settings', ['tab' => 'rules'])->with('success', 'Rule settings saved.');
        }

        if ($tab === 'kb') {
            $this->saveArticle($request);

            return redirect()->route('admin.ai-manager.settings', ['tab' => 'kb'])->with('success', 'Guide saved.');
        }

        $values = $this->tabValues($request, $tab);
        $error = $this->validateTab($tab, $values);
        if ($error) {
            return back()->withErrors(['settings' => $error])->withInput();
        }
        AiManagerSettings::save($values, $userId);

        return redirect()->route('admin.ai-manager.settings', ['tab' => $tab])->with('success', 'Settings saved.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->authorizeSettings();
        $tab = (string) $request->input('tab', 'general');
        $field = $request->input('field');
        AiManagerSettings::reset($tab, (string) auth()->id(), is_string($field) && $field !== '' ? $field : null);

        return redirect()->route('admin.ai-manager.settings', ['tab' => $tab])->with('success', 'Reset to default.');
    }

    public function dryRun(Request $request, AiManagerAuditService $audit): JsonResponse
    {
        $this->authorizeSettings();
        $rule = (string) $request->input('rule', '');
        abort_unless(array_key_exists($rule, config('ai_manager.rules', [])), 422);
        $result = $audit->run(null, true, $rule);

        return response()->json([
            'ok' => true,
            'rule' => $rule,
            'matches' => (int) ($result['matches'][$rule] ?? $result['found'] ?? 0),
        ]);
    }

    public function rebuildCatalog(AdminKnowledgeService $knowledge): RedirectResponse
    {
        $this->authorizeSettings();
        $count = $knowledge->rebuild();

        return redirect()->route('admin.ai-manager.settings', ['tab' => 'kb'])->with('success', 'Page catalog rebuilt with '.$count.' pages.');
    }

    private function authorizeSettings(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->user_type === 'super-admin' || Gate::check('ai_manager_settings_update')), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function tabValues(Request $request, string $tab): array
    {
        return match ($tab) {
            'general' => [
                'enabled' => $request->boolean('enabled'),
                'assistant_enabled' => $request->boolean('assistant_enabled'),
                'timezone' => (string) $request->input('timezone', 'Asia/Kolkata'),
                'audit.fast_minutes' => (int) $request->input('audit_fast_minutes', 5),
                'audit.standard_minutes' => (int) $request->input('audit_standard_minutes', 30),
                'audit.deep_at' => (string) $request->input('audit_deep_at', '02:00'),
            ],
            'assistant' => [
                'assistant_enabled' => $request->boolean('assistant_enabled'),
                'assistant.roles' => array_values((array) $request->input('assistant_roles', [])),
                'assistant.scope' => (string) $request->input('assistant_scope', 'permitted'),
                'assistant.disabled_user_ids' => array_values((array) $request->input('assistant_disabled_user_ids', [])),
                'assistant.tools' => $this->toolMatrix($request),
            ],
            'actions' => [
                'actions.enabled' => $request->boolean('actions_enabled'),
                'actions.confirm_minutes' => (int) $request->input('actions_confirm_minutes', 10),
                'actions.allowed' => $this->actionToggles($request),
                'actions.roles' => $this->actionRoles($request),
            ],
            'notifications' => [
                'notifications.bell' => $request->boolean('notifications_bell'),
                'notifications.fcm' => $request->boolean('notifications_fcm'),
                'notifications.working_hours_start' => (string) $request->input('working_hours_start', '09:00'),
                'notifications.working_hours_end' => (string) $request->input('working_hours_end', '20:00'),
                'notifications.weekdays' => array_map('intval', (array) $request->input('weekdays', [])),
                'notifications.holidays' => array_values(array_filter(array_map('trim', preg_split('/\s*,\s*/', (string) $request->input('holidays', '')) ?: []))),
                'notifications.outside_hours' => (string) $request->input('outside_hours', 'digest'),
                'notifications.max_per_hour' => (int) $request->input('max_per_hour', 10),
                'notifications.min_severity' => (string) $request->input('min_severity', 'high'),
                'notifications.renotify' => (string) $request->input('renotify', 'severity_bump'),
                'notifications.renotify_hours' => (int) $request->input('renotify_hours', 24),
                'digest.employee_enabled' => $request->boolean('digest_employee_enabled'),
                'digest.leaders_enabled' => $request->boolean('digest_leaders_enabled'),
                'digest.super_admin_enabled' => $request->boolean('digest_super_admin_enabled'),
                'digest.employee_at' => (string) $request->input('digest_employee_at', '09:30'),
                'digest.leaders_at' => (string) $request->input('digest_leaders_at', '10:00'),
                'digest.daily_work_enabled' => $request->boolean('digest_daily_work_enabled'),
                'digest.daily_work_at' => (string) $request->input('digest_daily_work_at', '22:30'),
            ],
            'escalation' => [
                'escalation.enabled' => $request->boolean('escalation_enabled'),
                'escalation.chain' => (string) $request->input('escalation_chain', 'team_lead_then_super'),
                'escalation.critical_minutes' => (int) $request->input('critical_minutes', 30),
                'escalation.high_minutes' => (int) $request->input('high_minutes', 240),
                'escalation.super_admin_hours' => (int) $request->input('super_admin_hours', 24),
                'escalation.triage' => (string) $request->input('escalation_triage', 'gate_holders'),
                'escalation.triage_user_ids' => array_values((array) $request->input('triage_user_ids', [])),
                'escalation.team_lead_by_user' => $this->teamMap($request),
            ],
            'model' => [
                'model.provider' => (string) $request->input('model_provider', 'gemini'),
                'model.model' => (string) $request->input('model_name', 'gemini-2.5-flash'),
                'model.max_tool_rounds' => (int) $request->input('max_tool_rounds', 10),
                'model.max_output_tokens' => (int) $request->input('max_output_tokens', 4096),
                'model.daily_token_budget' => (int) $request->input('daily_token_budget', 200000),
                'digest.use_ai' => $request->boolean('digest_use_ai'),
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function validateTab(string $tab, array $values): ?string
    {
        if ($tab === 'general') {
            if (($values['audit.fast_minutes'] ?? 0) < 1 || ($values['audit.standard_minutes'] ?? 0) < 1) {
                return 'Audit intervals must be positive.';
            }
        }
        if ($tab === 'notifications') {
            if (($values['notifications.working_hours_end'] ?? '') <= ($values['notifications.working_hours_start'] ?? '')) {
                return 'Working-hour end must be after start.';
            }
            if (config('ai_manager.enabled') && empty($values['notifications.bell']) && empty($values['notifications.fcm'])) {
                return 'Turn on at least one notification channel while AI Manager is enabled.';
            }
            if (($values['notifications.max_per_hour'] ?? 0) < 1) {
                return 'The hourly push limit must be positive.';
            }
        }
        if ($tab === 'escalation') {
            if (($values['escalation.critical_minutes'] ?? 0) < 1 || ($values['escalation.high_minutes'] ?? 0) < 1) {
                return 'Escalation times must be positive.';
            }
            if (($values['escalation.critical_minutes'] ?? 0) > ($values['escalation.high_minutes'] ?? 0)) {
                return 'Critical escalation must be at or under high escalation.';
            }
        }
        if ($tab === 'actions' && ($values['actions.confirm_minutes'] ?? 0) < 1) {
            return 'Confirm-card expiry must be positive.';
        }
        if ($tab === 'model' && (($values['model.max_tool_rounds'] ?? 0) < 1 || ($values['model.daily_token_budget'] ?? 0) < 1)) {
            return 'Model limits must be positive.';
        }

        return null;
    }

    private function saveRules(Request $request, string $userId): void
    {
        $posted = (array) $request->input('rules', []);
        $rows = [];
        foreach (config('ai_manager.rules', []) as $key => $rule) {
            $row = (array) ($posted[$key] ?? []);
            $thresholds = [];
            foreach (['hours', 'minutes', 'days', 'count', 'score', 'seconds', 'critical_hours', 'critical_minutes', 'recent_days'] as $field) {
                if (array_key_exists($field, $row) && $row[$field] !== '') {
                    $thresholds[$field] = max(1, (int) $row[$field]);
                }
            }
            if (! empty($rule['field_choices']) || array_key_exists('fields', $rule)) {
                $thresholds['fields'] = array_values(array_map('strval', (array) ($row['fields'] ?? [])));
            }
            $rows[$key] = [
                'enabled' => ! empty($row['enabled']),
                'severity_override' => in_array(($row['severity'] ?? ''), ['critical', 'high', 'medium', 'low'], true) ? $row['severity'] : ($rule['severity'] ?? 'medium'),
                'threshold_json' => $thresholds,
                'notify_owner' => ! empty($row['notify_owner']),
                'notify_team_lead' => ! empty($row['notify_team_lead']),
                'escalate_after_minutes' => ($row['escalate_after_minutes'] ?? '') !== '' ? max(1, (int) $row['escalate_after_minutes']) : null,
            ];
        }
        AiManagerSettings::saveRules($rows, $userId, $request->boolean('confirm_disable'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function ruleRows(): array
    {
        AiManagerSettings::apply();
        $rows = [];
        foreach (config('ai_manager.rules', []) as $key => $rule) {
            $rows[$key] = $rule + [
                'notify_owner' => $rule['notify_owner'] ?? true,
                'notify_team_lead' => $rule['notify_team_lead'] ?? false,
                'escalate_after_minutes' => $rule['escalate_after_minutes'] ?? '',
            ];
        }

        return $rows;
    }

    private function seedKb(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ai_assistant_kb_articles')) {
            return;
        }
        $existing = \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->pluck('slug')->all();
        foreach (glob(resource_path('assistant-kb/*.md')) ?: [] as $file) {
            if (in_array(basename($file, '.md'), $existing, true)) {
                continue;
            }
            $raw = (string) file_get_contents($file);
            if (! preg_match('/^---\n(.*?)\n---\n(.*)$/s', $raw, $match)) {
                continue;
            }
            $meta = [];
            foreach (preg_split('/\n/', $match[1]) ?: [] as $line) {
                if (! str_contains($line, ':')) {
                    continue;
                }
                [$k, $v] = array_map('trim', explode(':', $line, 2));
                $meta[$k] = $v;
            }
            \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->insert([
                'id' => (string) Str::uuid(),
                'slug' => basename($file, '.md'),
                'title' => (string) ($meta['title'] ?? basename($file, '.md')),
                'keywords' => (string) ($meta['keywords'] ?? ''),
                'body' => trim($match[2]),
                'related_routes' => (string) ($meta['related_routes'] ?? ''),
                'enabled' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function saveArticle(Request $request): void
    {
        $data = $request->validate([
            'slug' => 'required|string|max:120',
            'title' => 'required|string|max:180',
            'keywords' => 'nullable|string|max:500',
            'body' => 'required|string',
            'related_routes' => 'nullable|string|max:500',
        ]);
        $id = (string) $request->input('id', '');
        $payload = [
            'slug' => $data['slug'],
            'title' => $data['title'],
            'keywords' => (string) ($data['keywords'] ?? ''),
            'body' => $data['body'],
            'related_routes' => (string) ($data['related_routes'] ?? ''),
            'enabled' => $request->boolean('enabled', true) ? 1 : 0,
            'updated_at' => now(),
        ];
        if ($id !== '') {
            \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->where('id', $id)->update($payload);
        } else {
            $payload['id'] = (string) Str::uuid();
            $payload['created_at'] = now();
            \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->insert($payload);
        }
    }

    /**
     * @return list<object>
     */
    private function articles(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ai_assistant_kb_articles')) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->orderBy('title')->get()->all();
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function toolMatrix(Request $request): array
    {
        $matrix = [];
        foreach (['employee', 'team_lead', 'super_admin'] as $role) {
            foreach (['navigation', 'how_to', 'own_findings', 'team_findings', 'bi', 'sql', 'financial'] as $tool) {
                $matrix[$role][$tool] = $request->boolean('tool_'.$role.'_'.$tool);
            }
        }

        return $matrix;
    }

    /**
     * @return array<string, bool>
     */
    private function actionToggles(Request $request): array
    {
        $allowed = [];
        foreach (array_keys(config('ai_manager.actions.allowed', [])) as $action) {
            $allowed[$action] = $request->boolean('action_'.$action);
        }

        return $allowed;
    }

    /**
     * @return array<string, list<string>>
     */
    private function actionRoles(Request $request): array
    {
        $roles = [];
        foreach (array_keys(config('ai_manager.actions.allowed', [])) as $action) {
            $roles[$action] = array_values((array) $request->input('action_roles_'.$action, []));
        }

        return $roles;
    }

    /**
     * @return array<string, string>
     */
    private function teamMap(Request $request): array
    {
        $map = [];
        foreach ((array) $request->input('team_lead_by_user', []) as $employeeId => $leadId) {
            if (is_string($employeeId) && is_string($leadId) && $leadId !== '') {
                $map[$employeeId] = $leadId;
            }
        }

        return $map;
    }
}
