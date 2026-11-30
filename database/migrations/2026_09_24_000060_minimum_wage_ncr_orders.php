<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 6B-B — Verified NCR minimum-wage configuration (insert only).
 *
 * One row per wage order (versions ARE the order numbers), scoped to the
 * issuing region. Sector rates ride inside the payload because each order
 * sets all of its sectors in a single issuance:
 *
 * - NCR-26 (effective 2025-07-18): non-agriculture 695; agriculture,
 *   retail/service (<=15 workers) and manufacturing (<10 workers) 658.
 *   Source: DOLE announcement 2025-06-30 (Sec. Laguesma) + NWPC.
 * - NCR-28 (effective 2026-09-26): non-agriculture 755; agriculture,
 *   retail/service (<=15 workers) and manufacturing (<10 workers) 718.
 *   Source: WO NCR-28 official PDF (nwpc.dole.gov.ph), issued 2026-09-07,
 *   published 2026-09-11. NCR-27 never took effect (enjoined; litigation
 *   ongoing) and is deliberately NOT represented — no backpay or
 *   second-tranche logic is configured here.
 *
 * No other region is configured (no verified rows): unmatched regions
 * resolve to null and fail safe. No employee is classified by this
 * migration — classification lives only in employment_history rows that
 * operators create. No wage amounts touch employee records.
 *
 * SAFETY: insert-only; down() removes ONLY these two rows. No payroll,
 * employee, or history table is modified.
 */
return new class extends Migration
{
    private const KEY = 'wage.minimum';

    public function up(): void
    {
        $now = now()->toDateTimeString();

        DB::table('payroll_rule_configs')->insert([
            [
                'rule_key' => self::KEY,
                'version' => 'NCR-26',
                'effective_date' => '2025-07-18',
                'end_date' => null,
                'scope' => 'region:NCR',
                'status' => 'active',
                'source_reference' => 'WO NCR-26 (DOLE announcement 2025-06-30, Sec. Laguesma; NWPC), effective 2025-07-18',
                'payload' => json_encode([
                    'order' => 'NCR-26',
                    'region' => 'NCR',
                    'sectors' => [
                        'non-agriculture' => 695,
                        'agriculture' => 658,
                        'retail-service-small' => 658,
                        'manufacturing-small' => 658,
                    ],
                    'basis_hours' => 8,
                    'currency' => 'PHP',
                ]),
                'notes' => 'NCR daily minimum wage, pre-September-2026 baseline. Superseded in effect by NCR-28 from 2026-09-26; row preserved for effective-dated history.',
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'rule_key' => self::KEY,
                'version' => 'NCR-28',
                'effective_date' => '2026-09-26',
                'end_date' => null,
                'scope' => 'region:NCR',
                'status' => 'active',
                'source_reference' => 'WO NCR-28 official PDF (nwpc.dole.gov.ph), issued 2026-09-07, published 2026-09-11, effective 2026-09-26',
                'payload' => json_encode([
                    'order' => 'NCR-28',
                    'region' => 'NCR',
                    'sectors' => [
                        'non-agriculture' => 755,
                        'agriculture' => 718,
                        'retail-service-small' => 718,
                        'manufacturing-small' => 718,
                    ],
                    'basis_hours' => 8,
                    'currency' => 'PHP',
                ]),
                'notes' => 'Current NCR daily minimum wage. NCR-27 (enjoined, never effective) intentionally absent — no backpay/second-tranche logic.',
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('payroll_rule_configs')
            ->where('rule_key', self::KEY)
            ->whereIn('version', ['NCR-26', 'NCR-28'])
            ->delete();
    }
};
