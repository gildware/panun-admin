<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SECTION = 'provider';

    /** @var list<string> */
    private const NAMED_ROLES = [
        'Employee',
        'Member',
        'Team Lead',
        'HR Manager',
        'Accounts Manager',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_accesses')) {
            return;
        }

        foreach ($this->targetRoleIds() as $roleId) {
            $this->ensureRoleCanViewProvider((string) $roleId);
        }

        $this->ensureEmployeeOverridesCanView();
    }

    public function down(): void
    {
        // Keep provider list access; this migration only expands employee reach.
    }

    /**
     * @return list<string>
     */
    private function targetRoleIds(): array
    {
        $ids = DB::table('roles')
            ->whereIn('role_name', self::NAMED_ROLES)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        if (! Schema::hasTable('users') || ! Schema::hasTable('employee_role_sections')) {
            return array_values(array_unique($ids));
        }

        $employeeUserIds = DB::table('users')
            ->where('user_type', 'admin-employee')
            ->pluck('id');

        if ($employeeUserIds->isEmpty()) {
            return array_values(array_unique($ids));
        }

        $assignedRoleIds = DB::table('employee_role_sections')
            ->whereIn('employee_id', $employeeUserIds)
            ->pluck('role_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->all();

        return array_values(array_unique(array_merge($ids, $assignedRoleIds)));
    }

    private function ensureRoleCanViewProvider(string $roleId): void
    {
        $row = DB::table('role_accesses')
            ->where('role_id', $roleId)
            ->where('section_name', self::SECTION)
            ->first();

        if ($row) {
            if ((int) ($row->can_view ?? 0) === 1) {
                return;
            }

            DB::table('role_accesses')->where('id', $row->id)->update([
                'can_view' => 1,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('role_accesses')->insert([
            'role_id' => $roleId,
            'section_name' => self::SECTION,
            'can_view' => 1,
            'can_add' => 0,
            'can_update' => 0,
            'can_delete' => 0,
            'can_export' => 0,
            'can_manage_status' => 0,
            'can_approve_or_deny' => 0,
            'can_assign_serviceman' => 0,
            'can_give_feedback' => 0,
            'can_take_backup' => 0,
            'can_change_status' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function ensureEmployeeOverridesCanView(): void
    {
        if (! Schema::hasTable('employee_role_accesses') || ! Schema::hasTable('users')) {
            return;
        }

        $employeeIds = DB::table('users')
            ->where('user_type', 'admin-employee')
            ->pluck('id');

        if ($employeeIds->isEmpty()) {
            return;
        }

        DB::table('employee_role_accesses')
            ->whereIn('employee_id', $employeeIds)
            ->where('section_name', self::SECTION)
            ->where(function ($query) {
                $query->whereNull('can_view')->orWhere('can_view', 0);
            })
            ->update([
                'can_view' => 1,
                'updated_at' => now(),
            ]);
    }
};
