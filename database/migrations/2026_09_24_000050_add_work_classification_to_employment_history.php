<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 6B-A — Effective-dated work classification inputs.
 *
 * Adds ONLY the minimum nullable inputs needed for future statutory
 * minimum-wage and MWE rule resolution:
 * - work_region: wage jurisdiction of the work assignment (e.g. 'NCR',
 *   'III', 'VII'). Free text matching future wage-order scope tokens.
 * - wage_sector: establishment/sector classification for wage-order
 *   matching (e.g. 'non-agriculture', 'agriculture',
 *   'retail-service-small', 'manufacturing-small').
 *
 * WHY employment_history (not employees, not a new table): this table is
 * already append-only with effective_date/end_date + CHECK, indexed on
 * (employee_id, effective_date) — region/sector ride the existing
 * effective-dated history mechanism instead of duplicating it. A transfer
 * appends a new row; past rows are never rewritten.
 *
 * SAFETY:
 * - Both columns NULLABLE with no default: existing rows stay NULL
 *   (explicitly unclassified — never a guessed region/sector), and no
 *   backfill is performed.
 * - No wage amounts live here (or anywhere new): amounts belong to future
 *   versioned wage-order rule rows, never to employee records.
 * - No CHECK enum: scope tokens evolve with wage orders; validation (if
 *   ever needed) belongs to a future input flow, not to storage.
 * - Nothing reads these columns yet: no payroll/attendance/compensation
 *   behavior changes in this step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employment_history', function (Blueprint $table): void {
            $table->string('work_region', 30)->nullable();
            $table->string('wage_sector', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employment_history', function (Blueprint $table): void {
            $table->dropColumn(['work_region', 'wage_sector']);
        });
    }
};
