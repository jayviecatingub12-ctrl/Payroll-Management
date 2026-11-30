<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL compatibility fix — payroll_rule_configs.source_reference.
 *
 * WHY THIS EXISTS
 * ---------------
 * The column was declared VARCHAR(200) in 2026_09_24_000010. SQLite does NOT
 * enforce VARCHAR length, so the STEP 6A holiday-calendar v2 migration
 * (2026_09_24_000030) stored a ~280-character proclamation reference there
 * without complaint. PostgreSQL DOES enforce the declared length, so that
 * insert fails with:
 *
 *   SQLSTATE[22001]: String data, right truncated: 7
 *   ERROR: value too long for type character varying(200)
 *
 * …which aborts the whole migration run mid-way on a fresh Supabase database.
 *
 * FIX
 * ---
 * Widen source_reference to TEXT (unbounded). Verified-source references are
 * prose citations (statute + proclamation + circular chains) whose length is
 * not bounded by design, so TEXT is the correct type on PostgreSQL.
 *
 * SAFETY
 * ------
 * - Additive only: the column is not renamed, not dropped, and no data is
 *   modified. Monetary/payroll tables are untouched.
 * - SQLite is a deliberate no-op — it ignores the declared length, so the
 *   local development database keeps its existing (already-seeded) values
 *   without any rewrite.
 * - ORDERING: timestamped BEFORE 2026_09_24_000030 so a fresh PostgreSQL or
 *   Supabase database widens the column before the long v2 holiday insert
 *   runs. Both engines therefore converge to identical stored data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE payroll_rule_configs ALTER COLUMN source_reference TYPE TEXT');
    }

    public function down(): void
    {
        // Intentionally NOT reversed: shrinking back to VARCHAR(200) would fail
        // (or truncate) once a longer reference exists. Forward-only, matching
        // the project rollback policy (docs/DEPLOYMENT_CHECKLIST.md).
    }
};