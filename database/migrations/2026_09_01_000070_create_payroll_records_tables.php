<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-employee payroll records (STEP 03 — schema only).
 *
 * THE historical heart of the current project. Every employee processed in a run gets an
 * immutable snapshot row: calculated amounts are STORED (never recomputed)
 * and employee identity/department/position are snapshotted so later master
 * data changes cannot rewrite history (e.g. a 2026 payslip must not change
 * because of a 2027 promotion).
 *
 * Earnings/deductions architecture decision (documented in docs/04):
 * summary columns here give fast reporting and stable payslip structure;
 * payroll_record_earnings / payroll_record_deductions detail rows give
 * flexible, auditable per-type breakdowns for new earning/deduction types,
 * loans and reimbursements without schema changes.
 *
 * Employee deletion RESTRICTs once payroll exists — history survives.
 */
return new class extends Migration
{
    private function money(string $column): string
    {
        return "DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK ({$column} >= 0)";
    }

    public function up(): void
    {
        Schema::create('payroll_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();

            // Historical snapshots — preserve reporting accuracy over time.
            $table->string('employee_number_snapshot', 30)->nullable();
            $table->string('employee_name_snapshot', 150)->nullable();
            $table->string('department_snapshot', 100)->nullable();
            $table->string('position_snapshot', 100)->nullable();

            // Earnings snapshot (stored calculation result).
            $table->rawColumn('basic_pay', $this->money('basic_pay'));
            $table->rawColumn('allowances', $this->money('allowances'));
            $table->rawColumn('overtime_pay', $this->money('overtime_pay'));
            $table->rawColumn('night_differential_pay', $this->money('night_differential_pay'));
            $table->rawColumn('holiday_pay', $this->money('holiday_pay'));
            $table->rawColumn('special_holiday_pay', $this->money('special_holiday_pay'));
            $table->rawColumn('bonus_pay', $this->money('bonus_pay'));
            $table->rawColumn('incentive_pay', $this->money('incentive_pay'));
            $table->rawColumn('reimbursement_pay', $this->money('reimbursement_pay'));
            $table->rawColumn('other_earnings', $this->money('other_earnings'));
            $table->rawColumn('gross_pay', $this->money('gross_pay'));

            // Deductions snapshot. Employer shares are stored too so true
            // labor cost can later be computed without conflating it with
            // revenue.
            $table->rawColumn('sss_employee', $this->money('sss_employee'));
            $table->rawColumn('sss_employer', $this->money('sss_employer'));
            $table->rawColumn('philhealth_employee', $this->money('philhealth_employee'));
            $table->rawColumn('philhealth_employer', $this->money('philhealth_employer'));
            $table->rawColumn('pagibig_employee', $this->money('pagibig_employee'));
            $table->rawColumn('pagibig_employer', $this->money('pagibig_employer'));
            $table->rawColumn('withholding_tax', $this->money('withholding_tax'));
            $table->rawColumn('loan_deductions', $this->money('loan_deductions'));
            $table->rawColumn('other_deductions', $this->money('other_deductions'));
            $table->rawColumn('total_deductions', $this->money('total_deductions'));

            $table->rawColumn('net_pay', $this->money('net_pay'));

            $table->string('calculation_version', 30)->nullable();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','calculated','reviewed','approved','finalized','paid','voided','reversed'))");
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index('employee_id');
            $table->index('status');
        });

        Schema::create('payroll_record_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_record_id')->constrained('payroll_records')->cascadeOnDelete();
            $table->string('earning_type', 60);
            $table->string('description', 150)->nullable();
            $table->rawColumn('hours', 'DECIMAL(6,2) NULL CHECK (hours IS NULL OR hours >= 0)')->nullable();
            $table->rawColumn('amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (amount >= 0)');
            $table->timestamps();

            $table->index('payroll_record_id');
            $table->index('earning_type');
        });

        Schema::create('payroll_record_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_record_id')->constrained('payroll_records')->cascadeOnDelete();
            $table->string('deduction_type', 60);
            // Optional reference, e.g. an employee_loans / schedule id.
            $table->string('reference', 60)->nullable();
            $table->rawColumn('amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (amount >= 0)');
            $table->timestamps();

            $table->index('payroll_record_id');
            $table->index('deduction_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_record_deductions');
        Schema::dropIfExists('payroll_record_earnings');
        Schema::dropIfExists('payroll_records');
    }
};