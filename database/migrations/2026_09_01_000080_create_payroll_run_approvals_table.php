<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll run approval history (STEP 03 — schema only).
 *
 * Append-only audit trail of lifecycle events on a payroll run. The status
 * column on payroll_runs holds the CURRENT state; this table holds the
 * full historical trail of who acted when. No authorization logic here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_run_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->rawColumn('action', "VARCHAR(20) NOT NULL CHECK (action IN ('calculated','reviewed','approved','finalized','paid','voided','reversed'))");
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('acted_at');
            // Append-only: created_at only, no updated_at.
            $table->timestamp('created_at')->nullable();

            $table->index('payroll_run_id');
            $table->index('action');
            $table->index('acted_by');
            $table->index('acted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_run_approvals');
    }
};
