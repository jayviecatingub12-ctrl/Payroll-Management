<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 22 — Benefits & HMO module (ADDITIVE ONLY).
 *
 * The STEP 03 benefit foundation tables (benefit_plans, benefit_eligibility,
 * benefit_enrollments, benefit_balances, benefit_utilizations) already exist
 * and are REUSED — nothing here creates a duplicate table or drops a column.
 *
 * What this migration adds:
 *
 * 1. benefit_plans — HMO coverage fields (coverage_level,
 *    maximum_coverage_amount) and the plan-level default contribution split
 *    (employee_contribution_amount / employer_contribution_amount) used as
 *    the enrollment snapshot source.
 * 2. benefit_enrollments — the per-enrollment contribution SNAPSHOT columns
 *    (authoritative, auditable; Payroll integration deliberately NOT done in
 *    this step).
 * 3. NEW benefit_contribution_records — append-only contribution change
 *    history per enrollment (history-preserving; no destructive updates).
 * 4. NEW benefit_dependents — employee-owned benefit dependents (HMO/benefit
 *    coverage only; minimum necessary data, never a duplicate employee).
 * 5. NEW benefit_enrollment_dependents — which dependents are covered by a
 *    given enrollment.
 * 6. NEW benefit_enrollment_events — append-only lifecycle event log
 *    (enrolled/activated/suspended/resumed/terminated/expired/
 *    contribution_changed) powering the read-only Benefits History view.
 *
 * NOTE: the STEP 03 benefit_enrollments.status CHECK constraint does not
 * include an `expired` value. Rather than destructively rebuilding that
 * constraint, "expired" is a DERIVED display state (active + coverage end
 * date in the past) — see BenefitEnrollment::isEffectivelyExpired(). The
 * event type enum below still records an explicit `expired` event should a
 * business process mark one.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Plan-level HMO coverage + contribution defaults.
        Schema::table('benefit_plans', function (Blueprint $table) {
            $table->string('coverage_level', 50)->nullable();
            $table->decimal('maximum_coverage_amount', 12, 2)->nullable();
            $table->decimal('employee_contribution_amount', 12, 2)->nullable();
            $table->decimal('employer_contribution_amount', 12, 2)->nullable();

            $table->index('coverage_level');
        });

        // 2. Enrollment contribution snapshot (authoritative + auditable).
        Schema::table('benefit_enrollments', function (Blueprint $table) {
            $table->decimal('employee_contribution_amount', 12, 2)->nullable();
            $table->decimal('employer_contribution_amount', 12, 2)->nullable();
            $table->date('contribution_effective_date')->nullable();
        });

        // 3. Append-only contribution change history.
        Schema::create('benefit_contribution_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_enrollment_id')->constrained('benefit_enrollments')->cascadeOnDelete();
            $table->decimal('employee_contribution_amount', 12, 2)->default(0);
            $table->decimal('employer_contribution_amount', 12, 2)->default(0);
            $table->date('effective_date');
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->index('benefit_enrollment_id');
            $table->index('effective_date');
        });

        // 4. Employee-owned dependents (benefits-only data; no employee
        //    duplication, no government IDs, no contact details).
        Schema::create('benefit_dependents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('full_name', 150);
            $table->rawColumn('relationship', "VARCHAR(20) NOT NULL CHECK (relationship IN ('spouse','child','parent','sibling','other'))");
            $table->date('date_of_birth')->nullable();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','removed'))");
            $table->timestamps();

            $table->index('employee_id');
        });

        // 5. Dependents covered by a specific enrollment.
        Schema::create('benefit_enrollment_dependents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_enrollment_id')->constrained('benefit_enrollments')->cascadeOnDelete();
            $table->foreignId('benefit_dependent_id')->constrained('benefit_dependents')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['benefit_enrollment_id', 'benefit_dependent_id']);
        });

        // 6. Append-only enrollment lifecycle events (read-only history).
        Schema::create('benefit_enrollment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_enrollment_id')->constrained('benefit_enrollments')->cascadeOnDelete();
            $table->rawColumn('event_type', "VARCHAR(30) NOT NULL CHECK (event_type IN ('enrolled','activated','suspended','resumed','terminated','expired','contribution_changed','dependents_changed'))");
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->date('effective_date')->nullable();
            $table->string('description', 200)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('benefit_enrollment_id');
            $table->index('event_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('benefit_enrollment_events');
        Schema::dropIfExists('benefit_enrollment_dependents');
        Schema::dropIfExists('benefit_dependents');
        Schema::dropIfExists('benefit_contribution_records');

        Schema::table('benefit_enrollments', function (Blueprint $table) {
            $table->dropColumn([
                'employee_contribution_amount',
                'employer_contribution_amount',
                'contribution_effective_date',
            ]);
        });

        Schema::table('benefit_plans', function (Blueprint $table) {
            $table->dropIndex(['coverage_level']);
            $table->dropColumn([
                'coverage_level',
                'maximum_coverage_amount',
                'employee_contribution_amount',
                'employer_contribution_amount',
            ]);
        });
    }
};
