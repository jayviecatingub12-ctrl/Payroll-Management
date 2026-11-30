<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll run archiving — history-management state for completed runs.
 *
 * Additive only: no existing payroll_runs column is modified or dropped.
 *
 *   - payroll_runs.archived_at — when the run left the active list (NULL
 *     means the run stays in the default active directory).
 *   - payroll_runs.archived_by — the user who archived it (kept on the row
 *     like the existing acted_by/created_by bookkeeping columns).
 *
 * This is a history-visibility state, NOT a lifecycle status: the run keeps
 * its workflow status (finalized, paid or voided), totals, records,
 * payslips, approvals and audit trail. Only finalized/paid/voided runs may
 * be archived; restoration clears both columns. Archived runs are read-only
 * (enforced in PayrollRunService plus the record/calculation guards).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn('archived_at');
        });
    }
};
