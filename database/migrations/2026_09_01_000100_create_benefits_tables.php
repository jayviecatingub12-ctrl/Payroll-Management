<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Benefits / HMO foundation (STEP 03 — schema only).
 *
 * Fixes the legacy weakness where utilization was estimated from enrollment
 * counts: benefit_balances store entitlement per enrollment per period and
 * benefit_utilizations record ACTUAL usage events. Remaining balance is
 * deliberately NOT stored (it is derived: entitlement - used) — documented
 * in docs/04_DATABASE_PLAN.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        Schema::create('benefit_plans', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->string('plan_code', 40)->unique();
            $table->string('plan_name', 150);
            $table->rawColumn('plan_type', "VARCHAR(30) NOT NULL DEFAULT 'hmo' CHECK (plan_type IN ('hmo','insurance','wellness','allowance','other'))");
            $table->rawColumn('entitlement_type', "VARCHAR(20) NOT NULL DEFAULT 'amount' CHECK (entitlement_type IN ('amount','count','unlimited'))");
            $table->rawColumn('entitlement_amount', 'DECIMAL(12,2) NULL CHECK (entitlement_amount IS NULL OR entitlement_amount >= 0)')->nullable();
            $table->rawColumn('entitlement_count', 'INTEGER NULL CHECK (entitlement_count IS NULL OR entitlement_count >= 0)')->nullable();
            $table->rawColumn('entitlement_period', "VARCHAR(20) NULL CHECK (entitlement_period IS NULL OR entitlement_period IN ('monthly','quarterly','semi_annual','annual','per_enrollment'))")->nullable();
            $table->string('provider', 150)->nullable();
            $table->text('description')->nullable();
            $table->date('effective_date')->nullable();
            $table->rawColumn('end_date', $isSqlite
                ? 'DATE NULL CHECK (end_date IS NULL OR end_date >= effective_date)'
                : 'DATE NULL')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('plan_type');
            $table->index('is_active');
        });

        Schema::create('benefit_eligibility', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_plan_id')->constrained('benefit_plans')->cascadeOnDelete();
            $table->string('employment_type', 30)->nullable();
            $table->string('department', 100)->nullable();
            $table->string('position', 100)->nullable();
            $table->rawColumn('minimum_tenure_months', 'INTEGER NULL CHECK (minimum_tenure_months IS NULL OR minimum_tenure_months >= 0)')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('benefit_plan_id');
        });

        Schema::create('benefit_enrollments', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->foreignId('benefit_plan_id')->constrained('benefit_plans')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','active','suspended','terminated','declined'))");
            $table->date('enrollment_date')->nullable();
            $table->date('coverage_start_date')->nullable();
            $table->rawColumn('coverage_end_date', $isSqlite
                ? 'DATE NULL CHECK (coverage_end_date IS NULL OR coverage_end_date >= coverage_start_date)'
                : 'DATE NULL')->nullable();
            $table->string('reference_number', 60)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('benefit_plan_id');
            $table->index('employee_id');
            $table->index('status');
        });

        Schema::create('benefit_balances', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->foreignId('benefit_enrollment_id')->constrained('benefit_enrollments')->cascadeOnDelete();
            $table->date('period_start');
            $table->rawColumn('period_end', $isSqlite
                ? 'DATE NOT NULL CHECK (period_end >= period_start)'
                : 'DATE NOT NULL');
            $table->rawColumn('entitled_amount', 'DECIMAL(12,2) NULL CHECK (entitled_amount IS NULL OR entitled_amount >= 0)')->nullable();
            $table->rawColumn('entitled_count', 'INTEGER NULL CHECK (entitled_count IS NULL OR entitled_count >= 0)')->nullable();
            $table->rawColumn('used_amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (used_amount >= 0)');
            $table->rawColumn('used_count', 'INTEGER NOT NULL DEFAULT 0 CHECK (used_count >= 0)');
            $table->timestamps();

            $table->unique(['benefit_enrollment_id', 'period_start']);
        });

        Schema::create('benefit_utilizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_enrollment_id')->constrained('benefit_enrollments')->cascadeOnDelete();
            // Optional linkage to a claims record (e.g. reimbursed HMO claim).
            $table->foreignId('claim_id')->nullable()->constrained('claims')->nullOnDelete();
            $table->date('utilization_date');
            $table->rawColumn('used_amount', 'DECIMAL(12,2) NULL CHECK (used_amount IS NULL OR used_amount >= 0)')->nullable();
            $table->rawColumn('used_count', 'INTEGER NULL CHECK (used_count IS NULL OR used_count >= 0)')->nullable();
            $table->string('description', 200)->nullable();
            $table->string('reference_number', 60)->nullable();
            $table->timestamps();

            $table->index('benefit_enrollment_id');
            $table->index('utilization_date');
            $table->index('claim_id');
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE benefit_plans ADD CONSTRAINT ck_benefit_plans_end_date CHECK (end_date IS NULL OR end_date >= effective_date)');
            DB::statement('ALTER TABLE benefit_enrollments ADD CONSTRAINT ck_benefit_enrollments_coverage_end CHECK (coverage_end_date IS NULL OR coverage_end_date >= coverage_start_date)');
            DB::statement('ALTER TABLE benefit_balances ADD CONSTRAINT ck_benefit_balances_period_end CHECK (period_end >= period_start)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('benefit_utilizations');
        Schema::dropIfExists('benefit_balances');
        Schema::dropIfExists('benefit_enrollments');
        Schema::dropIfExists('benefit_eligibility');
        Schema::dropIfExists('benefit_plans');
    }
};