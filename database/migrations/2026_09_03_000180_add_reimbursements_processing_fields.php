<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claims & Reimbursement — additive reimbursement processing fields (STEP 16).
 *
 * The STEP 03 reimbursements table already covers the full reimbursement
 * document (reimbursement_number, claim link, amount, status, payment_method,
 * processed_by, paid_at, remarks). This ADDITIVE migration only adds:
 *
 *   - payment_reference  — the finance/payment reference number shown on the
 *     remittance/voucher (nullable; not every payment method has one),
 *   - processed_at       — when the reimbursement entered the processed stage
 *     (distinct from reimbursed/paid_at),
 *   - UNIQUE(claim_id)   — hard database-level guarantee that a claim can be
 *     reimbursed at most once (the service also pre-checks; this makes the
 *     rule race-safe).
 *
 * Nothing in the STEP 03 table is modified, dropped or reinterpreted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reimbursements', function (Blueprint $table) {
            $table->string('payment_reference', 100)->nullable()->after('payment_method');
            $table->timestamp('processed_at')->nullable()->after('remarks');
            $table->unique('claim_id');
        });
    }

    public function down(): void
    {
        Schema::table('reimbursements', function (Blueprint $table) {
            $table->dropUnique(['claim_id']);
            $table->dropColumn(['processed_at', 'payment_reference']);
        });
    }
};