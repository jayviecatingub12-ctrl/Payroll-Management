<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

/**
 * Leave type reference data (codes + names only).
 *
 * No entitlement amounts are seeded: leave balances remain an HR policy
 * decision outside this system, and seeding amounts would fabricate policy.
 * Types are inactive-safe (is_active flag) and idempotent via code lookup.
 */
class LeaveTypeSeeder extends Seeder
{
    /**
     * @return list<array{code: string, name: string, description: string}>
     */
    public static function types(): array
    {
        return [
            ['code' => 'sick', 'name' => 'Sick Leave', 'description' => 'Leave taken due to personal illness.'],
            ['code' => 'vacation', 'name' => 'Vacation Leave', 'description' => 'Planned personal time off.'],
            ['code' => 'emergency', 'name' => 'Emergency Leave', 'description' => 'Urgent unforeseen matters.'],
            ['code' => 'maternity', 'name' => 'Maternity Leave', 'description' => 'Statutory maternity leave.'],
            ['code' => 'paternity', 'name' => 'Paternity Leave', 'description' => 'Statutory paternity leave.'],
        ];
    }

    public function run(): void
    {
        foreach (self::types() as $type) {
            LeaveType::query()->firstOrCreate(
                ['code' => $type['code']],
                ['name' => $type['name'], 'description' => $type['description'], 'is_active' => true],
            );
        }
    }
}
