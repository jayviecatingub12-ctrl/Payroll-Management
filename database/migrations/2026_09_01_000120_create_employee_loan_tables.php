<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loans and deduction schedules (STEP 03 — schema only).
 *
 * Schedules represent the ONGOING obligation; payroll_records capture only
 * the historical deduction actually applied in a run (linked back via
 * loan_deduction_schedules.payroll_record_id). No loan math here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->rawColumn('loan_type', "VARCHAR(30) NOT NULL CHECK (loan_type IN ('sss','pagibig','company','salary_advance','other'))");
            $table->string('loan_reference', 60)->nullable();
            $table->rawColumn('principal_amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (principal_amount >= 0)');
            $table->rawColumn('interest_rate', 'DECIMAL(5,2) NULL CHECK (interest_rate IS NULL OR interest_rate >= 0)')->nullable();
            $table->rawColumn('installment_amount', 'DECIMAL(12,2) NULL CHECK (installment_amount IS NULL OR installment_amount >= 0)')->nullable();
            $table->rawColumn('number_of_installments', 'INTEGER NULL CHECK (number_of_installments IS NULL OR number_of_installments >= 0)')->nullable();
            $table->date('start_date')->nullable();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','active','completed','defaulted','cancelled','written_off'))");
            $table->string('description', 200)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('employee_id');
            $table->index('loan_type');
            $table->index('status');
        });

        Schema::create('loan_deduction_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained('employee_loans')->cascadeOnDelete();
            $table->rawColumn('installment_number', 'INTEGER NOT NULL CHECK (installment_number >= 1)');
            $table->date('due_date')->nullable();
            $table->rawColumn('amount_due', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (amount_due >= 0)');
            $table->rawColumn('amount_paid', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (amount_paid >= 0)');
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','deducted','paid','skipped','cancelled'))");
            $table->timestamp('paid_at')->nullable();
            // Payroll record that actually deducted this installment (audit link).
            $table->foreignId('payroll_record_id')->nullable()->constrained('payroll_records')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_loan_id', 'installment_number']);
            $table->index('status');
            $table->index('due_date');
            $table->index('payroll_record_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_deduction_schedules');
        Schema::dropIfExists('employee_loans');
    }
};