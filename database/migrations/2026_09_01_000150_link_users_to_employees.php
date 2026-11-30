<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 04 — User ↔ Employee linkage (additive).
 *
 * Relationship decision:
 * - users.employee_id is NULLABLE: administrators/system users may exist
 *   without an employee record.
 * - UNIQUE(employee_id): one employee may have at most one user account.
 * - SET NULL on employee deletion: deleting an employee never deletes or
 *   blocks the user account — the link is simply cleared.
 * - Deleting a USER never touches the employees table (no reverse FK).
 *
 * This preserves future Employee Self-Service functionality without
 * modifying the STEP 03 employee schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('employee_id')
                ->nullable()
                ->after('remember_token')
                ->constrained('employees')
                ->nullOnDelete();

            $table->unique('employee_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['employee_id']);
            $table->dropConstrainedForeignId('employee_id');
        });
    }
};
