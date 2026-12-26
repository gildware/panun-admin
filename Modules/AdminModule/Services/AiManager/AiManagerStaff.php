<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Collection;
use Modules\UserManagement\Entities\User;

class AiManagerStaff
{
    /**
     * @return Collection<int, User>
     */
    public function activeAdmins(): Collection
    {
        return User::query()
            ->whereIn('user_type', ['super-admin', 'admin-employee'])
            ->where('is_active', 1)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function teamLeads(): Collection
    {
        return User::query()
            ->where('user_type', 'admin-employee')
            ->where('is_active', 1)
            ->whereHas('roles', fn ($query) => $query->where('role_name', 'Team Lead'))
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function superAdmins(): Collection
    {
        return User::query()
            ->where('user_type', 'super-admin')
            ->where('is_active', 1)
            ->get();
    }

    /**
     * Unowned findings go to team leads, then super-admins.
     *
     * @return Collection<int, User>
     */
    public function triageRecipients(): Collection
    {
        if (config('ai_manager.escalation.triage') === 'selected') {
            $ids = array_filter((array) config('ai_manager.escalation.triage_user_ids', []));
            if ($ids !== []) {
                return User::query()->whereIn('id', $ids)->where('is_active', 1)->get();
            }
        }

        $leads = $this->teamLeads();

        return $leads->isNotEmpty() ? $leads->concat($this->superAdmins())->unique('id')->values() : $this->superAdmins();
    }

    /**
     * @return Collection<int, User>
     */
    public function escalationRecipients(): Collection
    {
        if (config('ai_manager.escalation.chain') === 'super_admin') {
            return $this->superAdmins();
        }

        $leads = $this->teamLeads();

        return $leads->isNotEmpty() ? $leads : $this->superAdmins();
    }

    /**
     * @return Collection<int, User>
     */
    public function leaderDigestRecipients(): Collection
    {
        return $this->teamLeads()->concat($this->superAdmins())->unique('id')->values();
    }

    public function find(?string $userId): ?User
    {
        $userId = trim((string) $userId);
        if ($userId === '' || $userId === '0') {
            return null;
        }

        return User::query()
            ->where('id', $userId)
            ->whereIn('user_type', ['super-admin', 'admin-employee'])
            ->where('is_active', 1)
            ->first();
    }

    public function displayName(?User $user): string
    {
        if (! $user) {
            return 'Unassigned';
        }

        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : (string) $user->id;
    }
}
