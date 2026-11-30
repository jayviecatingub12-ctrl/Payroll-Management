<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * ONLY system configuration data is seeded (roles, permissions, the RBAC
     * matrix). No users, no default credentials, no business data — the first
     * administrator is created via `php artisan payroll:create-admin`.
     */
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            LeaveTypeSeeder::class,
        ]);
    }
}

