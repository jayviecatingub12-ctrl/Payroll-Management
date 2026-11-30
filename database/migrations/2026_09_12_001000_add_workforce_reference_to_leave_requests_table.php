<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 26 — Workforce leave ownership transfer.
 *
 * Idempotency key for Workforce → Payroll approved-leave synchronization.
 * Workforce is authoritative for submission/approval; Payroll consumes only
 * approved rows for Attendance & Timekeeping display. The stable Workforce
 * leave identity (wf-leave-{id}-approved) is stored here so retries replay
 * the existing row instead of duplicating it.
 *
 * Nullable + unique: pre-existing Payroll leave rows keep NULL, and multiple
 * NULLs coexist. This is cross-system correlation metadata, NOT a foreign
 * key: the databases remain separate and no joins cross systems. No existing
 * rows are modified by this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->string('workforce_reference', 100)->nullable()->unique()->after('decision_remarks');
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropUnique(['workforce_reference']);
            $table->dropColumn('workforce_reference');
        });
    }
};
