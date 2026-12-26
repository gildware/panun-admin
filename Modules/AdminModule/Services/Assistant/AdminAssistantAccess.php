<?php

namespace Modules\AdminModule\Services\Assistant;

use Illuminate\Support\Facades\Gate;
use Modules\UserManagement\Entities\User;

class AdminAssistantAccess
{
    private static ?User $contextUser = null;

    private const ASSISTANT_TOOLS = [
        'find_admin_page',
        'get_record_link',
        'how_to',
        'explain_current_page',
        'list_my_findings',
        'get_next_steps',
    ];

    private const FINANCIAL_TOOLS = [
        'get_business_dashboard_overview',
        'get_dashboard_snapshot',
        'get_business_reports',
        'query_ledger',
        'query_transactions',
        'query_withdraw_requests',
        'query_pending_provider_balances',
        'run_sql_analytics',
    ];

    public static function begin(User $user): void
    {
        self::$contextUser = $user;
    }

    public static function end(): void
    {
        self::$contextUser = null;
    }

    public static function canUse(?User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user || ! in_array($user->user_type, ['super-admin', 'admin-employee'], true)
            || ! Gate::forUser($user)->allows('ai_assistant_view')) {
            return false;
        }
        if (! config('admin_assistant.enabled', false) || ! config('ai_manager.assistant_enabled', false)) {
            return false;
        }
        $disabled = (array) config('ai_manager.assistant.disabled_user_ids', []);
        if (in_array((string) $user->id, $disabled, true)) {
            return false;
        }
        $roles = (array) config('ai_manager.assistant.roles', ['employee', 'team_lead', 'super_admin']);

        return $roles === [] || in_array(self::profile($user), $roles, true);
    }

    public static function profile(?User $user = null): string
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return 'employee';
        }
        if ($user->user_type === 'super-admin') {
            return 'super_admin';
        }
        if (is_team_lead($user)) {
            return 'team_lead';
        }

        return 'employee';
    }

    public static function seesTeamFindings(?User $user = null): bool
    {
        return in_array(self::profile($user), ['super_admin', 'team_lead'], true);
    }

    /**
     * @return list<string>
     */
    public static function allowedToolNames(?User $user = null): array
    {
        $user = $user ?? auth()->user();
        $names = self::ASSISTANT_TOOLS;
        if (self::seesTeamFindings($user)) {
            $names[] = 'list_team_findings';
            $names[] = 'analyze_employee_activity';
        }
        if (self::profile($user) === 'super_admin') {
            foreach (\Modules\AdminModule\Services\AdminBusinessAiToolExecutor::functionDeclarations() as $declaration) {
                $name = (string) ($declaration['name'] ?? '');
                if ($name !== '' && ! in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        }

        return array_values(array_filter($names, fn (string $name) => self::allowsTool($name, $user)));
    }

    public static function allowsTool(string $name, ?User $user = null): bool
    {
        $user = $user ?? self::$contextUser ?? auth()->user();
        if (! $user || ! self::canUse($user)) {
            return false;
        }

        $profile = self::profile($user);
        $tools = (array) config('ai_manager.assistant.tools.'.$profile, []);
        if (in_array($name, ['find_admin_page', 'get_record_link', 'explain_current_page'], true)) {
            return (bool) ($tools['navigation'] ?? true);
        }
        if ($name === 'how_to') {
            return (bool) ($tools['how_to'] ?? true);
        }
        if (in_array($name, ['list_my_findings', 'get_next_steps'], true)) {
            return (bool) ($tools['own_findings'] ?? true);
        }

        if (in_array($name, ['list_team_findings', 'analyze_employee_activity'], true)) {
            return in_array($profile, ['super_admin', 'team_lead'], true) && (bool) ($tools['team_findings'] ?? false);
        }

        if ($profile !== 'super_admin') {
            return false;
        }

        if ($name === 'run_sql_analytics' && empty($tools['sql'])) {
            return false;
        }
        if (in_array($name, self::FINANCIAL_TOOLS, true) && empty($tools['financial'])) {
            return false;
        }
        if (empty($tools['bi']) && ! in_array($name, self::FINANCIAL_TOOLS, true) && $name !== 'run_sql_analytics') {
            return false;
        }

        if (in_array($name, self::FINANCIAL_TOOLS, true)) {
            return $user->user_type === 'super-admin'
                || Gate::forUser($user)->check('transaction_view')
                || Gate::forUser($user)->check('report_view');
        }

        return true;
    }

    /**
     * Talk With AI keeps its current tool access. The floating assistant turns
     * this check on for the length of one chat turn.
     */
    public static function executorCallAllowed(string $tool): bool
    {
        if (self::$contextUser === null) {
            return true;
        }

        return self::allowsTool($tool, self::$contextUser);
    }

    public static function canOpenRecord(User $user, string $type, object $record): bool
    {
        if (self::seesTeamFindings($user)) {
            return true;
        }

        $userId = (string) $user->id;

        return match ($type) {
            'lead' => self::ownsOrOpen($userId, (string) ($record->handled_by ?? ''), (string) ($record->created_by ?? '')),
            'booking' => self::ownsOrOpen($userId, (string) ($record->assignee_id ?? '')),
            default => true,
        };
    }

    private static function ownsOrOpen(string $userId, string ...$ownerIds): bool
    {
        foreach ($ownerIds as $ownerId) {
            $ownerId = trim($ownerId);
            if ($ownerId === '' || $ownerId === '0' || strcasecmp($ownerId, 'AI') === 0) {
                return true;
            }
            if ($ownerId === $userId) {
                return true;
            }
        }

        return false;
    }
}
