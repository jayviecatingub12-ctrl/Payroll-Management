<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll runs (STEP 03 — schema only).
 *
 * A run is the CONTAINER for one calculation event over a period.
 * Per-employee amounts live in payroll_records, not here. Run totals are
 * stored snapshots for historical auditability.
 *
 * Deletion decisions: runs RESTRICT against period deletion, and payroll
 * records RESTRICT against run deletion — no cascade deletes through the
 * payroll history chain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->string('run_number', 60)->unique();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','calculated','reviewed','approved','finalized','paid','voided','reversed'))");
            $table->rawColumn('total_employees', 'INTEGER NOT NULL DEFAULT 0 CHECK (total_employees >= 0)');
            $table->rawColumn('gross_amount', 'DECIMAL(14,2) NOT NULL DEFAULT 0 CHECK (gross_amount >= 0)');
            $table->rawColumn('total_deductions', 'DECIMAL(14,2) NOT NULL DEFAULT 0 CHECK (total_deductions >= 0)');
            $table->rawColumn('net_amount', 'DECIMAL(14,2) NOT NULL DEFAULT 0 CHECK (net_amount >= 0)');
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('voided_reason')->nullable();
            // For reversal runs: which previous run this run reverses.
            $table->foreignId('reversed_from_run_id')->nullable()->constrained('payroll_runs')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('payroll_period_id');
            $table->index('status');
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_runs');
    }
};
