<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Shared\Enums\SystemRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Dedicated TEST accounts for login and RBAC verification.
 *
 * Idempotent: safe to run any number of times. It touches ONLY the two
 * addresses below — no other user is created, modified, or removed, and no
 * role or permission is altered (RbacSeeder converges those separately).
 *
 * Test credentials are documented for manual testing; passwords are stored
 * exclusively via Hash::make(), never plaintext.
 */
class TestAccountsSeeder extends Seeder
{
    public const ADMIN_NAME = 'Test System Administrator';

    public const ADMIN_EMAIL = 'test.admin@example.test';

    public const EMPLOYEE_NAME = 'Test Employee';

    public const EMPLOYEE_EMAIL = 'test.employee@example.test';

    public const PASSWORD = 'Testing123!';

    public function run(): void
    {
        $this->call(RbacSeeder::class);

        $this->ensureAccount(self::ADMIN_NAME, self::ADMIN_EMAIL, SystemRole::Admin);
        $this->ensureAccount(self::EMPLOYEE_NAME, self::EMPLOYEE_EMAIL, SystemRole::Employee);
    }

    private function ensureAccount(string $name, string $email, SystemRole $role): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        // Only these two dedicated addresses are ever written here.
        $user->forceFill([
            'name' => $name,
            'is_active' => true,
            'must_change_password' => false,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);

        // Keep the documented credential working without touching any other
        // account: only (re)set the password when it does not verify.
        if (! $user->exists || ! Hash::check(self::PASSWORD, (string) $user->password)) {
            $user->password = Hash::make(self::PASSWORD);
        }

        $user->save();

        // Attach the required role without disturbing other role grants.
        $roleId = Role::query()->where('slug', $role->value)->value('id');

        if ($roleId !== null) {
            $user->roles()->syncWithoutDetaching([$roleId]);
        }

        return $user->refresh();
    }
}
