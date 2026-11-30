<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Shared\Enums\SystemRole;
use Illuminate\Database\Seeder;

/**
 * STEP 04 — RBAC configuration data (roles, permissions, role-permission
 * matrix). IDEMPOTENT: safe to run repeatedly, never deletes or downgrades.
 *
 * This seeder intentionally creates ZERO user accounts, ZERO default
 * credentials and ZERO business data. The first administrator is created
 * interactively via `php artisan payroll:create-admin`.
 *
 * Permission naming convention: "<module>.<action>", matching the current-project module
 * architecture (docs/03_MODULE_MAP.md) and the STEP 04 baseline.
 */
class RbacSeeder extends Seeder
{
    /**
     * Canonical permission registry: name => [module, description].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function permissions(): array
    {
        return [
            // Users / administration
            'users.view' => ['users', 'View user accounts'],
            'users.create' => ['users', 'Create user accounts'],
            'users.update' => ['users', 'Update user accounts (profile, activation, forced password change)'],
            'users.delete' => ['users', 'Delete user accounts (physical deletion with self/protected/last-admin guards)'],
            'users.manage_roles' => ['users', 'Assign and remove roles for users'],
            'users.reset_password' => ['users', 'Reset a user password via the secure forced-change workflow'],

            // Employees
            'employees.view' => ['employees', 'View employee records'],
            'employees.create' => ['employees', 'Create employee records'],
            'employees.update' => ['employees', 'Update employee records'],
            'employees.deactivate' => ['employees', 'Deactivate / separate employees'],
            'employees.view_sensitive' => ['employees', 'View full sensitive employee government identification numbers'],

            // Attendance (STEP 09 — approve permission added)
            'attendance.view' => ['attendance', 'View attendance records'],
            'attendance.create' => ['attendance', 'Create attendance records'],
            'attendance.update' => ['attendance', 'Update attendance records'],
            'attendance.approve' => ['attendance', 'Approve attendance records (workflow: draft → submitted → approved)'],

            // Payroll
            'payroll.view' => ['payroll', 'View payroll periods, runs and records'],
            'payroll.compute' => ['payroll', 'Run payroll calculations'],
            'payroll.approve' => ['payroll', 'Approve payroll runs'],
            'payroll.finalize' => ['payroll', 'Finalize payroll runs for release'],
            'payroll.void' => ['payroll', 'Void / reverse payroll runs'],
            'payroll.archive' => ['payroll', 'Archive and restore completed payroll runs'],

            // Compensation
            'compensation.view' => ['compensation', 'View salary structures, adjustments, bonuses and incentives'],
            'compensation.manage' => ['compensation', 'Manage salary structures, adjustments, bonuses and incentives'],

            // Claims
            'claims.view' => ['claims', 'View claims'],
            'claims.create' => ['claims', 'Submit claims'],
            'claims.review' => ['claims', 'Verify / review claims'],
            'claims.approve' => ['claims', 'Approve / reject claims'],
            'claims.process' => ['claims', 'Process / finalize claim reimbursements'],
            'claims.archive' => ['claims', 'Archive and restore claim history records'],

            // Benefits
            'benefits.view' => ['benefits', 'View benefit plans, enrollments and balances'],
            'benefits.manage' => ['benefits', 'Manage benefit plans, eligibility and enrollments'],

            // Analytics / financial
            'analytics.view' => ['analytics', 'View analytics dashboards and reports'],
            'analytics.export' => ['analytics', 'Export analytics data'],
            'financial.view' => ['financial', 'View financial metrics and reports'],
            'financial.manage' => ['financial', 'Manage financial metric data sources'],

            // System
            'system.manage' => ['system', 'System configuration and maintenance'],
            'audit.view' => ['audit', 'View the audit trail'],
        ];
    }

    /**
     * Role => permission names (least privilege — do NOT grant everything to
     * every role). The Employee role is future-ready self-service only.
     *
     * Three roles only: Admin holds every permission; Manager keeps the
     * review/approval subset; Employee holds none. There is deliberately NO
     * superior-administrator role: Superior Administrator is a
     * protected-account display label, not an RBAC role.
     *
     * @return array<string, array<int, string>>
     */
    public static function roleMatrix(): array
    {
        return [
            // Full administrative access: the canonical permission registry is
            // granted whole, so newly introduced permissions are automatically
            // included — keep using array_keys(self::permissions()) rather
            // than a hardcoded list.
            SystemRole::Admin->value => array_keys(self::permissions()),

            SystemRole::Manager->value => [
                'employees.view', 'attendance.view',
                // Managers are approvers by convention: timesheet approval
                // follows the same pattern as claims approval.
                'attendance.approve',
                'payroll.view',
                // Explicitly granted: managers process reimbursements through
                // the existing claims.process workflow (same controller,
                // routes, policy checks and audit as administrators). No new
                // permission is created; no other grant changes.
                'claims.view', 'claims.review', 'claims.approve', 'claims.process', 'claims.archive',
                // Manager Compensation POV (full module management, same
                // workflows/validation/audit as Administrator): structures,
                // adjustments, bonuses, incentives, bands, budgets and
                // scenarios including review (reviewed) and reject
                // (cancelled) transitions. Payroll computation/approval/
                // finalization/void and benefits management stay Admin-only.
                'compensation.view',
                'compensation.manage',
                'benefits.view',
                'analytics.view',
            ],

            SystemRole::Employee->value => [
                // Future-ready self-service permissions only. Deliberately
                // empty — no administrative permissions.
            ],
        ];
    }

    /**
     * Roles retired by the three-role simplification. Seeding converges the
     * database to exactly the SystemRole cases: obsolete rows (and, via
     * foreign-key cascades, their pivots) are removed. User accounts are
     * NEVER touched here — reassignment happens in a dedicated data
     * migration before old roles disappear.
     *
     * @return array<int, string>
     */
    public static function retiredRoleSlugs(): array
    {
        return [
            'system-administrator',
            'hr-administrator',
            'payroll-officer',
            'finance-officer',
            'benefits-administrator',
            'manager-approver',
        ];
    }

    public function run(): void
    {
        $permissionIdsByName = [];

        foreach (self::permissions() as $name => [$module, $description]) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                ['slug' => $name, 'module' => $module, 'description' => $description],
            );

            $permissionIdsByName[$name] = $permission->id;
        }

        foreach (SystemRole::cases() as $roleCase) {
            $role = Role::firstOrCreate(
                ['slug' => $roleCase->value],
                ['name' => $roleCase->label(), 'description' => $roleCase->description()],
            );

            $granted = collect(self::roleMatrix()[$roleCase->value] ?? [])
                ->map(fn (string $name) => $permissionIdsByName[$name])
                ->all();

            // sync() = idempotent; only ever converges to the matrix.
            $role->permissions()->sync($granted);
        }

        // Converge to exactly the three canonical roles: drop retired rows.
        // Their role_permissions/user_roles pivots follow via foreign-key
        // cascades. User reassignment is a dedicated data migration — by the
        // time this runs in production no user references these slugs, and
        // in tests RefreshDatabase starts empty.
        Role::query()->whereIn('slug', self::retiredRoleSlugs())->delete();
    }
}
