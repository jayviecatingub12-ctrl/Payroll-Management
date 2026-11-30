<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 05A remediation (PHASE 1, item 2) — correct legacy audit timestamps.
 *
 * Background: audit rows written before the AuditLogger fix were persisted by
 * the database CURRENT_TIMESTAMP column default, which stores UTC while the
 * application runs in Asia/Manila (UTC+8) — those rows are 8 hours behind app
 * time. AuditLogger now writes created_at => now() explicitly, so only LEGACY
 * rows (written before the cutover constant below) need the +8 hour shift.
 *
 * Safety / scope
 * --------------
 * - Rows are shifted ONLY when they predate CUTOVER_AT (the moment the
 *   AuditLogger timestamp fix landed). Post-fix rows are Laravel-written
 *   local-time values and are excluded by construction, so this migration can
 *   never corrupt data written by the corrected code path.
 * - Driver-aware statements (SQLite / PostgreSQL); no other table is touched,
 *   no rows are created or deleted.
 * - APPLY ONCE: the single-execution guarantee is Laravel's migrations
 *   bookkeeping (the row recorded in the `migrations` table). The statement
 *   must NEVER be executed out-of-band (tinker, SQL client, ad-hoc script):
 *   because each run adds another 8 hours, repeating it over-shifts every
 *   legacy row (this happened once during development and was repaired by
 *   restoring the authoritative values from the pre-shift backup). Changing
 *   the guard to a value-only test cannot make the shift self-cancelling —
 *   shifting preserves "oldness" — so bookkeeping is the guard of record.
 */
return new class extends Migration
{
    /**
     * The instant the AuditLogger created_at fix was released (Asia/Manila).
     * Rows before this are DB-default UTC values; rows after are local-time.
     */
    private const CUTOVER_AT = '2026-09-20 17:35:00';

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement(sprintf(
                "UPDATE audit_logs
                    SET created_at = created_at + interval '8 hours'
                  WHERE created_at < timestamp '%s'",
                self::CUTOVER_AT,
            ));
        } elseif ($driver === 'sqlite') {
            DB::statement(sprintf(
                "UPDATE audit_logs
                    SET created_at = datetime(created_at, '+8 hours')
                  WHERE created_at < '%s'",
                self::CUTOVER_AT,
            ));
        }
        // Other drivers are intentionally left untouched — the correction is
        // defined only for the two drivers this project documents.
    }

    public function down(): void
    {
        // Not reversible by design: audit timestamps are append-only data and
        // the original UTC values cannot be distinguished from legitimate
        // local-time values after the fact, so there is no safe down().
    }
};
