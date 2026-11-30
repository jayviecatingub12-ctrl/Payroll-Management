<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 6A — Holiday calendar v2 (Eid 2026 regular holidays).
 *
 * Adds the two verified 2026 regular holidays that postdate the v1 calendar:
 * - 2026-03-20 — Eid'l Fitr (PNA 2026-03-20; regular holiday nationwide)
 * - 2026-05-27 — Eid'l Adha (Proclamation No. 1264, signed 2026-05-21 per
 *   RA 9849; PCO news release; PSA advisory 26CRS01-2220)
 *
 * Every v1 entry is preserved verbatim. Versioning (not overwrite):
 * - v1 (effective 2025-09-03) is marked `superseded` — never deleted, so the
 *   append-only history stays intact;
 * - v2 (same effective window 2025-09-03, higher id) becomes the row the
 *   existing effective-date resolver selects for all covered dates. The same
 *   window is deliberate: Eid'l Fitr (March) predates the last proclamation
 *   (May), so a later effective date would leave Jan–May periods resolving
 *   the incomplete v1.
 * - `eid_pending` flips to false; `special_working` (2026-02-25) unchanged.
 *
 * No other rule key is touched. In particular: no BIR, SSS, wage, rest-day,
 * piece-rate, 13th-month, de-minimis or bi-weekly values are added here —
 * those remain UNVERIFIED/pending per the Step 6A source assessment.
 *
 * SAFETY: insert + one status flip on our own v1 row only. down() removes
 * the v2 row and restores v1 to active. No payroll table is touched.
 */
return new class extends Migration
{
    private const V1 = 'v1';

    private const V2 = 'v2';

    public function up(): void
    {
        $now = now()->toDateTimeString();

        DB::table('payroll_rule_configs')
            ->where('rule_key', 'holiday.calendar')
            ->where('version', self::V1)
            ->update(['status' => 'superseded', 'updated_at' => $now]);

        DB::table('payroll_rule_configs')->insert([
            'rule_key' => 'holiday.calendar',
            'version' => self::V2,
            'effective_date' => '2025-09-03',
            'end_date' => null,
            'scope' => null,
            'status' => 'active',
            'source_reference' => 'Proclamation No. 1006, s. 2025 (signed 2025-09-03; PCO/PNA official text) + Proclamation No. 1264 (Eid’l Adha 2026-05-27, signed 2026-05-21 per RA 9849; PCO/PSA) + PNA 2026-03-20 (Eid’l Fitr 2026-03-20)',
            'payload' => json_encode([
                'proclamation' => 'No. 1006, s. 2025 + No. 1264 (Eid’l Adha)',
                'regular' => [
                    '2026-01-01', '2026-03-20', '2026-04-02', '2026-04-03',
                    '2026-04-09', '2026-05-01', '2026-05-27', '2026-06-12',
                    '2026-08-31', '2026-11-30', '2026-12-25', '2026-12-30',
                ],
                'special' => [
                    '2026-02-17', '2026-04-04', '2026-08-21', '2026-11-01',
                    '2026-11-02', '2026-12-08', '2026-12-24', '2026-12-31',
                ],
                'special_working' => ['2026-02-25'],
                'eid_pending' => false,
            ]),
            'notes' => '2026 nationwide calendar incl. both Eid regular holidays. Special working day = ordinary.',
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('payroll_rule_configs')
            ->where('rule_key', 'holiday.calendar')
            ->where('version', self::V2)
            ->delete();

        DB::table('payroll_rule_configs')
            ->where('rule_key', 'holiday.calendar')
            ->where('version', self::V1)
            ->update(['status' => 'active', 'updated_at' => now()->toDateTimeString()]);
    }
};
