<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance & Timekeeping (STEP 09 — workflow / provenance columns).
 *
 * The STEP 03 attendance_records table already carries the factual hour
 * buckets (regular, overtime, night differential, regular/special holiday,
 * late/undertime minutes). This migration ADDs only the columns the module
 * genuinely lacked — it never rewrites or drops existing data:
 *
 *   - rest_day_hours         factual rest-day worked hours bucket
 *   - source                 where the record came from (manual/import/biometric)
 *   - approval_status        draft → submitted → approved / rejected workflow
 *   - submitted_at/approved_at/rejected_at/approved_by/rejection_reason
 *                            workflow bookkeeping (approved_by → users)
 *   - leave_request_id       nullable reference for future Leave integration
 *                            (leave_requests already exists, schema-ready)
 *
 * CHECK constraints mirror the STEP 03 style (portable rawColumn SQL). All
 * additions are nullable or defaulted, so existing rows remain valid.
 */
return new class extends Migration
{
    private function hours(string $column): string
    {
        return "DECIMAL(5,2) NOT NULL DEFAULT 0 CHECK ({$column} >= 0)";
    }

    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->rawColumn('rest_day_hours', $this->hours('rest_day_hours'));
            $table->rawColumn('source', "VARCHAR(20) NOT NULL DEFAULT 'manual' CHECK (source IN ('manual','import','biometric'))");
            $table->rawColumn('approval_status', "VARCHAR(20) NOT NULL DEFAULT 'draft' CHECK (approval_status IN ('draft','submitted','approved','rejected'))");

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();

            // Future Leave integration: an on_leave attendance day may point
            // at the leave request that justifies it. Nullable — never required.
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->nullOnDelete();

            $table->index('approval_status');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['leave_request_id']);
            $table->dropIndex(['approval_status']);
            $table->dropColumn([
                'rest_day_hours',
                'source',
                'approval_status',
                'submitted_at',
                'approved_at',
                'approved_by',
                'rejected_at',
                'rejection_reason',
                'leave_request_id',
            ]);
        });
    }
};
