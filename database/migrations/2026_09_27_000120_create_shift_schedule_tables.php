<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 6B-S — Shift / work-schedule DATA MODEL only (approved 6B-R design).
 *
 * Creates TWO empty tables and nothing else:
 * - shifts: shift master (code/name, start/end wall-clock times,
 *   scheduled hours, explicit cross-midnight flag, active flag and
 *   effective dates). No catalogue values are seeded here.
 * - employee_shift_assignments: dedicated effective-dated assignment
 *   (employee -> shift with effective_from/effective_to). EmploymentHistory
 *   is deliberately untouched: roster-frequency changes must not pollute
 *   employment-state snapshots.
 *
 * Append-only by convention (mirrors employment_history / salary_structures):
 * a schedule change closes the current row (effective_to) and appends a new
 * row; historical rows are never rewritten. Overlap exclusion between an
 * employee's assignments is an EXPLICIT LIMITATION: it cannot be expressed
 * portably across SQLite and PostgreSQL (no exclusion constraints), so no
 * CHECK or index guesses at it here. Resolution reads newest effective_from
 * first (id breaks ties), matching the established effective-date
 * convention — overlapping rows, if ever written, resolve deterministically
 * instead of failing loudly. A future input flow may add application-level
 * validation once the business rule is approved.
 *
 * SAFETY:
 * - Empty tables only: no seed data, no sample shifts, no production rows.
 * - No payroll/attendance behavior reads these tables yet: 06b aggregation,
 *   07 rule-driven payroll, approvals, statutory, withholding, de minimis,
 *   minimum wage, reports, payslips, ESS and UI are untouched.
 * - time_in/time_out stay factual; duty_code gains no new meaning.
 * - Shifts are deactivated (is_active / effective_to), never deleted while
 *   referenced: shift_id is RESTRICTed so history cannot be orphaned.
 * - CHECK portability follows the employment-foundation pattern (inline on
 *   SQLite, ALTER TABLE on PostgreSQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        Schema::create('shifts', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            // Asia/Manila wall-clock times (TIME, no timezone: PH has no DST).
            // No CHECK links end_time to start_time: overnight windows are
            // declared explicitly via cross_midnight, never inferred.
            $table->time('start_time');
            $table->time('end_time');
            $table->rawColumn('scheduled_hours', $isSqlite
                ? 'DECIMAL(5,2) NOT NULL DEFAULT 0 CHECK (scheduled_hours >= 0)'
                : 'DECIMAL(5,2) NOT NULL DEFAULT 0');
            $table->boolean('cross_midnight')->default(false);
            $table->boolean('is_active')->default(true);
            $table->date('effective_from');
            $table->rawColumn('effective_to', $isSqlite
                ? 'DATE NULL CHECK (effective_to IS NULL OR effective_to >= effective_from)'
                : 'DATE NULL')->nullable();
            $table->timestamps();

            $table->index('is_active');
            $table->index('effective_from');
        });

        Schema::create('employee_shift_assignments', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            // RESTRICT: a referenced shift is deactivated, never deleted, so
            // assignment history can never be orphaned.
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->date('effective_from');
            $table->rawColumn('effective_to', $isSqlite
                ? 'DATE NULL CHECK (effective_to IS NULL OR effective_to >= effective_from)'
                : 'DATE NULL')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'effective_from']);
            $table->index('shift_id');
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE shifts ADD CONSTRAINT ck_shifts_scheduled_hours CHECK (scheduled_hours >= 0)');
            DB::statement('ALTER TABLE shifts ADD CONSTRAINT ck_shifts_effective_to CHECK (effective_to IS NULL OR effective_to >= effective_from)');
            DB::statement('ALTER TABLE employee_shift_assignments ADD CONSTRAINT ck_shift_assignments_effective_to CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_shift_assignments');
        Schema::dropIfExists('shifts');
    }
};
