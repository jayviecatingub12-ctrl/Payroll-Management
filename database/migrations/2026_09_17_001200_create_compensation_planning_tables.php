<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * INTEGRATED COMPENSATION PLANNING (Phase 2 thesis feature).
     *
     * ADDITIVE ONLY: no existing table is altered. Four planning tables
     * inside the existing Compensation domain:
     * - compensation_bands: salary ranges (grade/position/department).
     * - compensation_budgets: planning envelopes (company/dept/position).
     * - compensation_scenarios: hypothetical, never-applied planning sets.
     * - compensation_scenario_items: per-employee planning snapshots.
     *
     * History-preserving like the rest of Compensation: bands and budgets
     * are deactivated/archived, never deleted; scenarios move
     * draft → reviewed → cancelled and their item snapshots are immutable.
     * Nothing here writes salary_structures, payroll or any other
     * business table.
     *
     * No sample/fake rows are inserted — rows are created only by
     * authorized users through the Compensation UI.
     */
    public function up(): void
    {
        Schema::create('compensation_bands', function (Blueprint $table) {
            $table->id();
            $table->string('grade_level', 60);
            $table->string('position', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->decimal('min_salary', 12, 2);
            $table->decimal('midpoint_salary', 12, 2);
            $table->decimal('max_salary', 12, 2);
            $table->string('currency', 10)->default('PHP');
            $table->date('effective_date');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['position', 'department', 'is_active', 'effective_date'], 'bands_resolution_index');
        });

        Schema::create('compensation_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('scope_type', 20); // company|department|position
            $table->string('scope_value', 120)->nullable();
            $table->decimal('budget_amount', 14, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['scope_type', 'is_active'], 'budgets_scope_index');
        });

        Schema::create('compensation_scenarios', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('description', 1000)->nullable();
            $table->string('adjustment_type', 20); // percentage|fixed_amount
            $table->decimal('adjustment_value', 12, 2);
            $table->string('scope_type', 20); // company|department|position|employees
            $table->string('scope_value', 120)->nullable();
            $table->string('status', 12)->default('draft'); // draft|reviewed|cancelled
            $table->decimal('current_total', 14, 2)->default(0);
            $table->decimal('proposed_total', 14, 2)->default(0);
            $table->decimal('total_difference', 14, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'scope_type'], 'scenarios_status_scope_index');
        });

        Schema::create('compensation_scenario_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compensation_scenario_id')->constrained('compensation_scenarios')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->decimal('current_salary', 12, 2);
            $table->decimal('proposed_salary', 12, 2);
            $table->decimal('difference', 12, 2);
            $table->timestamps();

            $table->unique(['compensation_scenario_id', 'employee_id'], 'scenario_employee_unique');
            $table->index('compensation_scenario_id', 'scenario_items_scenario_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compensation_scenario_items');
        Schema::dropIfExists('compensation_scenarios');
        Schema::dropIfExists('compensation_budgets');
        Schema::dropIfExists('compensation_bands');
    }
};
