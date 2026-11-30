<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll contribution detail infrastructure (STEP 6B-K — schema only).
 *
 * Creates ONE new table (payroll_record_contributions): the approved
 * ownership-aware home for statutory contribution components (regular
 * EE/ER, EC employer-only, MPF/WISP EE/ER, and future programs).
 *
 * WHY a dedicated table (Step 6B-J design): the existing deduction flow
 * sums EVERY row into employee net (so employer-only amounts can never
 * live there), the earnings flow is equally wrong for employer costs, and
 * folding components into sss_employee/sss_employer would redefine their
 * pinned regular-only contracts. 06b aggregation never reads this table
 * (it queries earnings()/deductions() only), so aggregation is untouched
 * by construction.
 *
 * SAFETY / SCOPE
 * --------------
 * - Creates ONE new table. No existing table is altered, no column is
 *   added/renamed/deleted elsewhere, nothing is backfilled, nothing is
 *   seeded (table stays empty until a future calculation phase writes).
 * - Portable CHECK constraints mirror the STEP 03 style: single-column
 *   checks inline on both drivers; the cross-column ownership check is
 *   inline for SQLite and via ALTER TABLE for PostgreSQL (same pattern as
 *   the employee-foundation migration).
 * - Ownership invariant (exactly one applicable amount non-zero per
 *   owner) is enforced by the database AND by the model guard; the
 *   application never guesses ownership.
 * - Idempotency key: UNIQUE(payroll_record_id, program, component,
 *   rule_version) — a future writer regenerates rows per record without
 *   duplicates. (NULL rule_version rows compare distinct per standard
 *   SQL NULL semantics; writers always stamp a version.)
 */
return new class extends Migration
{
    private function money(string $column): string
    {
        return "DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK ({$column} >= 0)";
    }

    public function up(): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        // Ownership invariant: EE rows carry only employee_amount (non-zero),
        // ER rows carry only employer_amount (non-zero). Single-column amount
        // floors stay inline on both drivers; this cross-column rule follows
        // the driver-aware pattern (inline SQLite / ALTER PostgreSQL).
        $ownershipCheck = "(owner IN ('ee','er') AND ((owner = 'ee' AND employer_amount = 0 AND employee_amount > 0) OR (owner = 'er' AND employee_amount = 0 AND employer_amount > 0)))";

        Schema::create('payroll_record_contributions', function (Blueprint $table) use ($isSqlite, $ownershipCheck): void {
            $table->id();
            $table->foreignId('payroll_record_id')->constrained('payroll_records')->cascadeOnDelete();

            // Program + component (free strings, like earning/deduction
            // types — e.g. program 'sss', component 'regular_ee' / 'ec' /
            // 'mpf_ee' / 'mpf_er'). No fixed list is fabricated here.
            $table->string('program', 30);
            $table->string('component', 30);

            // Ownership: ONLY 'ee' or 'er' (cross-column invariant below).
            $table->rawColumn('owner', $isSqlite
                ? "VARCHAR(5) NOT NULL CHECK {$ownershipCheck}"
                : 'VARCHAR(5) NOT NULL');

            // Calculation basis (e.g. MSC). Nullable: not every future
            // component needs a salary-credit basis.
            $table->rawColumn('basis_msc', 'DECIMAL(12,2) NULL CHECK (basis_msc IS NULL OR basis_msc >= 0)')->nullable();

            // Exactly one side non-zero per owner (see ownership CHECK).
            $table->rawColumn('employee_amount', $this->money('employee_amount'));
            $table->rawColumn('employer_amount', $this->money('employer_amount'));

            // Source rule + writer stamp (idempotency + audit trail).
            $table->string('rule_key', 80)->nullable();
            $table->string('rule_version', 40)->nullable();
            $table->string('calculation_version', 30)->nullable();

            $table->timestamps();

            $table->unique(['payroll_record_id', 'program', 'component', 'rule_version']);
            $table->index('payroll_record_id');
            $table->index('program');
            $table->index('component');
            $table->index('owner');
            $table->index(['rule_key', 'rule_version']);
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE payroll_record_contributions ADD CONSTRAINT ck_payroll_record_contributions_owner CHECK '."(owner IN ('ee','er') AND ((owner = 'ee' AND employer_amount = 0 AND employee_amount > 0) OR (owner = 'er' AND employee_amount = 0 AND employer_amount > 0)))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_record_contributions');
    }
};
