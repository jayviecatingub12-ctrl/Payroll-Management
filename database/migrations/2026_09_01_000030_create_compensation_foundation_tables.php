<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compensation foundation (STEP 03 — schema only).
 *
 * Salary history is date-effective and append-oriented: a salary change
 * superseds (does not overwrite) the previous structure row, so any payroll
 * period can be reconstructed from the structure effective at that time.
 * No salary formulas or calculations are implemented here.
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

        Schema::create('salary_structures', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('effective_date');
            $table->rawColumn('end_date', $isSqlite
                ? 'DATE NULL CHECK (end_date IS NULL OR end_date >= effective_date)'
                : 'DATE NULL')->nullable();
            $table->rawColumn('base_salary', $this->money('base_salary'));
            $table->rawColumn('pay_frequency', "VARCHAR(20) NOT NULL DEFAULT 'semi_monthly' CHECK (pay_frequency IN ('monthly','semi_monthly','bi_weekly','weekly','daily'))");
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','superseded','cancelled'))");
            $table->string('currency', 3)->default('PHP');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'effective_date']);
            $table->index('status');
        });

        Schema::create('salary_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('adjustment_date');
            $table->rawColumn('adjustment_type', "VARCHAR(30) NOT NULL CHECK (adjustment_type IN ('merit','promotion','reclassification','market_adjustment','correction','other'))");
            $table->rawColumn('previous_amount', 'DECIMAL(12,2) NULL CHECK (previous_amount IS NULL OR previous_amount >= 0)')->nullable();
            $table->rawColumn('new_amount', $this->money('new_amount'));
            $table->rawColumn('percent_change', 'DECIMAL(8,4) NULL CHECK (percent_change IS NULL OR percent_change >= -100)')->nullable();
            $table->date('effective_date');
            $table->string('reason', 200)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'adjustment_date']);
            $table->index('adjustment_type');
        });

        Schema::create('bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->rawColumn('bonus_type', "VARCHAR(30) NOT NULL CHECK (bonus_type IN ('thirteenth_month','performance','signing','referral','anniversary','other'))");
            $table->rawColumn('amount', $this->money('amount'));
            $table->date('bonus_date');
            $table->string('description', 200)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'bonus_date']);
            $table->index('bonus_type');
        });

        Schema::create('incentives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->rawColumn('incentive_type', "VARCHAR(30) NOT NULL CHECK (incentive_type IN ('performance_incentive','sales_commission','referral_incentive','other'))");
            $table->rawColumn('amount', $this->money('amount'));
            $table->date('incentive_date');
            $table->string('description', 200)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'incentive_date']);
            $table->index('incentive_type');
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE salary_structures ADD CONSTRAINT ck_salary_structures_end_date CHECK (end_date IS NULL OR end_date >= effective_date)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('incentives');
        Schema::dropIfExists('bonuses');
        Schema::dropIfExists('salary_adjustments');
        Schema::dropIfExists('salary_structures');
    }
};