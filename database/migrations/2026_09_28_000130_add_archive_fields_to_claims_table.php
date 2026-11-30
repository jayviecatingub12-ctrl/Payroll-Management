<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claims History Archive — history-management state for claims (STEP 16+).
 *
 * Additive only: no existing claims column is modified or dropped.
 *
 *   - claims.archived_at — when the history record was archived (NULL means
 *     the claim stays in the normal Claim History list).
 *   - claims.archived_by — the user who archived it (kept on the record
 *     itself, mirroring the existing acted_by/paid_by bookkeeping columns;
 *     the audit log carries the full event).
 *
 * This is a history-management state, NOT a claim-status transition: the
 * claim status (e.g. paid) is never rewritten by archiving, no claim,
 * reimbursement or history row is deleted, and restoration simply clears
 * both columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn('archived_at');
        });
    }
};
