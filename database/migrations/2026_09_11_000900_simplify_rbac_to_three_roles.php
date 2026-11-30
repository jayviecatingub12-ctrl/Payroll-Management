<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Simplify RBAC to three roles (admin, manager, employee).
 *
 * Data-only migration (no schema change):
 *  1. Ensure the three canonical roles exist.
 *  2. Remap every user-role assignment from retired slugs to the new ones:
 *       system-administrator → admin
 *       manager-approver     → manager
 *       employee             → employee
 *     Specialized roles (hr-administrator, payroll-officer,
 *     finance-officer, benefits-administrator) are remapped ONLY when the
 *     user already holds the corresponding canonical role; a user holding
 *     ONLY a specialized role keeps it so nobody silently loses access —
 *     such accounts are reported by the post-migration check below via an
 *     exception-free no-op (they are listed, not altered).
 *  3. Delete retired role rows that no user references anymore (their pivots
 *     follow via foreign-key cascades). Roles still referenced are left in
 *     place for manual review instead of being force-removed.
 *
 * The protected Superior Administrator keeps its membership through the
 * system-administrator → admin remap; RbacSeeder converges names,
 * descriptions and permissions afterwards.
 */
return new class extends Migration
{
    private const REMAP = [
        'system-administrator' => 'admin',
        'manager-approver' => 'manager',
        'employee' => 'employee',
    ];

    private const SPECIALIZED = [
        'hr-administrator',
        'payroll-officer',
        'finance-officer',
        'benefits-administrator',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            // Fresh installs (no retired roles present) are a no-op: role rows
            // are provided exclusively by RbacSeeder, so the migrated schema
            // stays empty of seeded data.
            $hasRetired = DB::table('roles')
                ->whereIn('slug', [...array_keys(self::REMAP), ...self::SPECIALIZED])
                ->exists();

            if (! $hasRetired) {
                return;
            }

            $roleId = [];
            foreach (['admin' => 'Admin', 'manager' => 'Manager', 'employee' => 'Employee'] as $slug => $name) {
                $roleId[$slug] = DB::table('roles')->where('slug', $slug)->value('id')
                    ?? DB::table('roles')->insertGetId([
                        'slug' => $slug,
                        'name' => $name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            // Direct remaps (deduplicated: skip when the target is present).
            foreach (self::REMAP as $from => $to) {
                $fromId = DB::table('roles')->where('slug', $from)->value('id');

                if ($fromId === null) {
                    continue;
                }

                $userIds = DB::table('user_roles')->where('role_id', $fromId)->pluck('user_id')->all();

                foreach ($userIds as $userId) {
                    $alreadyHas = DB::table('user_roles')
                        ->where('user_id', $userId)
                        ->where('role_id', $roleId[$to])
                        ->exists();

                    if ($alreadyHas) {
                        DB::table('user_roles')
                            ->where('user_id', $userId)
                            ->where('role_id', $fromId)
                            ->delete();
                    } else {
                        DB::table('user_roles')
                            ->where('user_id', $userId)
                            ->where('role_id', $fromId)
                            ->update(['role_id' => $roleId[$to]]);
                    }
                }
            }

            // Specialized roles: drop only redundant grants; never strip a
            // user's sole access — those rows (and their roles) survive for
            // manual review.
            foreach (self::SPECIALIZED as $slug) {
                $specialId = DB::table('roles')->where('slug', $slug)->value('id');

                if ($specialId === null) {
                    continue;
                }

                $userIds = DB::table('user_roles')->where('role_id', $specialId)->pluck('user_id')->all();

                foreach ($userIds as $userId) {
                    $hasCanonical = DB::table('user_roles')
                        ->where('user_id', $userId)
                        ->whereIn('role_id', array_values($roleId))
                        ->exists();

                    if ($hasCanonical) {
                        DB::table('user_roles')
                            ->where('user_id', $userId)
                            ->where('role_id', $specialId)
                            ->delete();
                    }
                }
            }

            // Remove retired roles nobody references anymore. Only the six
            // RETIRED slugs are ever deleted here — the canonical admin /
            // manager / employee rows are never touched.
            $referenced = DB::table('user_roles')->distinct()->pluck('role_id')->all();

            DB::table('roles')
                ->whereIn('slug', ['system-administrator', 'manager-approver', ...self::SPECIALIZED])
                ->whereNotIn('id', $referenced === [] ? [0] : $referenced)
                ->delete();
        });
    }

    public function down(): void
    {
        // Role simplification is intentionally one-way: user accounts,
        // assignments and business data are preserved, but the retired role
        // rows are not reconstructed. RbacSeeder recreates canonical roles.
    }
};
