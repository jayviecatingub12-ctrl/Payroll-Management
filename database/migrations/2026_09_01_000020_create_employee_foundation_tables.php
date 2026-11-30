<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employee foundation (STEP 03 — schema only).
 *
 * - employee_number is the human-facing unique identifier.
 * - department / position are master-record text fields; historical changes
 *   are tracked separately in employment_history so past payroll snapshots
 *   never need to be rewritten.
 * - Government identification numbers are SENSITIVE. The schema stores them
 *   as nullable strings; before any real data is stored, application-level
 *   encryption, masked display and strict access control MUST be implemented
 *   (documented in docs/04_DATABASE_PLAN.md).
 *
 * Cross-column CHECK (separation_date >= hire_date):
 * - SQLite: inline in CREATE TABLE (SQLite cannot ALTER-add constraints).
 * - PostgreSQL: table-level constraint via ALTER TABLE (column-level checks
 *   in PostgreSQL may only reference their own column).
 */
return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        Schema::create('employees', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->string('employee_number', 30)->unique();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('suffix', 20)->nullable();
            $table->string('work_email', 150)->nullable()->unique();
            $table->string('personal_email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('department', 100)->nullable();
            $table->string('position', 100)->nullable();
            $table->rawColumn('employment_status', "VARCHAR(30) NOT NULL DEFAULT 'active' CHECK (employment_status IN ('active','on_leave','suspended','separated','retired','resigned','terminated'))");
            $table->rawColumn('employment_type', "VARCHAR(30) NULL CHECK (employment_type IS NULL OR employment_type IN ('regular','probationary','contractual','project_based','seasonal','part_time','consultant'))")->nullable();
            $table->date('hire_date');
            $table->rawColumn('separation_date', $isSqlite
                ? 'DATE NULL CHECK (separation_date IS NULL OR separation_date >= hire_date)'
                : 'DATE NULL')->nullable();

            // SENSITIVE — see migration header before enabling real data.
            $table->string('tax_identification_number', 30)->nullable();
            $table->string('sss_number', 30)->nullable();
            $table->string('philhealth_number', 30)->nullable();
            $table->string('pagibig_number', 30)->nullable();

            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('employment_status');
            $table->index('employment_type');
            $table->index('department');
            $table->index('position');
            $table->index('hire_date');
            $table->index('last_name');
        });

        Schema::create('employment_history', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            // History belongs to the employee record; hard-deleting an
            // employee with payroll history is blocked by payroll_records.
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('department', 100)->nullable();
            $table->string('position', 100)->nullable();
            $table->rawColumn('employment_type', "VARCHAR(30) NULL CHECK (employment_type IS NULL OR employment_type IN ('regular','probationary','contractual','project_based','seasonal','part_time','consultant'))")->nullable();
            $table->rawColumn('employment_status', "VARCHAR(30) NULL CHECK (employment_status IS NULL OR employment_status IN ('active','on_leave','suspended','separated','retired','resigned','terminated'))")->nullable();
            $table->date('effective_date');
            $table->rawColumn('end_date', $isSqlite
                ? 'DATE NULL CHECK (end_date IS NULL OR end_date >= effective_date)'
                : 'DATE NULL')->nullable();
            $table->string('reason', 150)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'effective_date']);
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE employees ADD CONSTRAINT ck_employees_separation_date CHECK (separation_date IS NULL OR separation_date >= hire_date)');
            DB::statement('ALTER TABLE employment_history ADD CONSTRAINT ck_employment_history_end_date CHECK (end_date IS NULL OR end_date >= effective_date)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_history');
        Schema::dropIfExists('employees');
    }
};