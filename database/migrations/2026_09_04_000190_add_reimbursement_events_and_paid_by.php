<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claims & Reimbursement — append-only reimbursement activity + payer (STEP 16).
 *
 * Additive only: nothing in the STEP 03 reimbursements table is modified or
 * dropped.
 *
 *   - reimbursements.paid_by — the finance user who completed the payment
 *     (distinct from processed_by, who started reimbursement processing).
 *     The payer is also recorded in the audit log; the column keeps the
 *     responsible party on the financial record itself.
 *   - reimbursement_events — the append-only reimbursement activity ledger
 *     (event_type IN processed|failed|retried|paid), mirroring the existing
 *     claim_verifications / claim_approvals append-only history pattern.
 *     Attempts are never deleted or overwritten: a failed payment leaves the
 *     reimbursement `processed` (retry allowed) and preserves the failure
 *     information + audit trail.
 *
 * The reimbursements.status CHECK constraint (pending|processed|paid|cancelled)
 * is intentionally NOT extended with a 'failed' value — altering a CHECK is a
 * non-additive table rebuild on SQLite. Failure/retry is modelled as events on
 * top of the unchanged status column, which keeps this migration additive and
 * SQLite/production safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reimbursements', function (Blueprint $table) {
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('reimbursement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reimbursement_id')->constrained('reimbursements')->restrictOnDelete();
            $table->rawColumn('event_type', "VARCHAR(30) NOT NULL CHECK (event_type IN ('processed','failed','retried','paid'))");
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('reimbursement_id');
            $table->index('event_type');
            $table->index('acted_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reimbursement_events');

        Schema::table('reimbursements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by');
        });
    }
};
