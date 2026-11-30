<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 6B-D — Piece-rate + rest-day roster INPUTS (data model only).
 *
 * Adds ONLY the minimum nullable inputs needed for FUTURE piece-rate
 * validation and effective-dated rest-day classification:
 * - pay_method: PAY-METHOD / worker-classification token only (e.g.
 *   'time-rated', 'piece-rate', 'pakyaw'). Free text matching the 6B-A
 *   work_region/wage_sector convention. NULL means unclassified (ordinary
 *   time-rated path unchanged) — never a guessed default.
 * - rest_days: recurring weekly rest-day assignment as a JSON array of
 *   weekday tokens (e.g. '["sunday"]' or '["saturday","sunday"]'). NULL
 *   means unassigned — never an assumed Saturday/Sunday. Multiple days
 *   are supported by construction (array, not a single-day column).
 *
 * WHY employment_history (not employees, not a new table): this table is
 * already append-only with effective_date/end_date + CHECK, indexed on
 * (employee_id, effective_date) — both inputs ride the existing
 * effective-dated history mechanism instead of duplicating it. A
 * pay-method change or roster change appends a new row; past rows are
 * never rewritten, so historical assignments survive transfers.
 *
 * SAFETY:
 * - Both columns NULLABLE with no default: existing rows stay NULL and
 *   no backfill is performed.
 * - No amounts live here (or anywhere new): piece-rate amounts belong to
 *   future versioned employer-specific rule rows (none verified yet),
 *   never to employee records.
 * - No CHECK enum: tokens evolve with verified employer data; validation
 *   (if ever needed) belongs to a future input flow, not to storage.
 * - Nothing reads these columns in payroll/attendance/compensation yet:
 *   no calculation behavior changes in this step. The attendance
 *   rest_day_hours bucket and attendance_status='rest_day' factual fields
 *   are untouched, and rest days are never inferred from attendance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employment_history', function (Blueprint $table): void {
            $table->string('pay_method', 30)->nullable();
            $table->text('rest_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employment_history', function (Blueprint $table): void {
            $table->dropColumn(['pay_method', 'rest_days']);
        });
    }
};
