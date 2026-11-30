<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll rule configuration foundation (STEP 33 — structure only).
 *
 * WHY THIS TABLE EXISTS (Step 2 design E+F/G): the payroll engine aggregates
 * explicit entries while attendance buckets, salary structures and payroll
 * record columns already exist — but there is NO versioned place to store the
 * future rule definitions (divisors, multipliers, windows, brackets, wage
 * orders, holiday calendar entries). This single generic table provides the
 * rule_key / version / effective_date / end_date / scope / status /
 * source_reference / payload pattern for all future categories WITHOUT
 * creating per-category business modules, and WITHOUT touching any existing
 * payroll, attendance, compensation, benefits, claims or loans table.
 *
 * SAFETY / SCOPE
 * --------------
 * - Creates ONE new table (payroll_rule_configs). No existing table is
 *   altered, no column is added elsewhere, no data is backfilled, nothing is
 *   seeded (table stays empty until verified sources are approved).
 * - Portable CHECK constraints mirror the STEP 03 style (SQLite inline,
 *   PostgreSQL via ALTER — same pattern as the compensation migration).
 * - History-preserving: UNIQUE(rule_key, version) allows many versions per
 *   key; old rows are superseded/cancelled, never deleted or overwritten.
 * - No legal values live here: payload defaults to NULL, source_reference is
 *   nullable. Absence of a row means "REQUIRES VERIFIED CURRENT SOURCE".
 */
return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        Schema::create('payroll_rule_configs', function (Blueprint $table) use ($isSqlite) {
            $table->id();

            // Rule identification + versioning (e.g. 'overtime.normal' / 'v1').
            $table->string('rule_key', 80);
            $table->string('version', 40);

            // Validity window (inclusive effective_date, nullable end_date).
            $table->date('effective_date');
            $table->rawColumn('end_date', $isSqlite
                ? 'DATE NULL CHECK (end_date IS NULL OR end_date >= effective_date)'
                : 'DATE NULL')->nullable();

            // Applicable scope: NULL = general; otherwise a specific scope
            // token (e.g. 'region:NCR', 'type:regular'). Specific scope wins
            // over general scope at resolution time.
            $table->string('scope', 80)->nullable();

            // Lifecycle: active | superseded | cancelled (history preserved).
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','superseded','cancelled'))");

            // Verified-source reference (wage order / circular / BIR table /
            // proclamation). NULL means "REQUIRES VERIFIED CURRENT SOURCE".
            $table->string('source_reference', 200)->nullable();

            // Rule payload (future multipliers, brackets, windows, rates).
            // NULL by default — no guessed values are ever stored here.
            $table->json('payload')->nullable();

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['rule_key', 'version']);
            $table->index(['rule_key', 'effective_date']);
            $table->index('status');
            $table->index('effective_date');
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE payroll_rule_configs ADD CONSTRAINT ck_payroll_rule_configs_end_date CHECK (end_date IS NULL OR end_date >= effective_date)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_rule_configs');
    }
};
