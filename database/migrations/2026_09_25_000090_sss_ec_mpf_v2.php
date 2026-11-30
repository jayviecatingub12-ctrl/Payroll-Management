<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 6B-H — Verified SSS EC + MPF/WISP configuration (insert only).
 *
 * Adds a NEW effective-dated version (v2) of statutory.sss carrying the
 * exact Employees' Compensation and Mandatory Provident Fund schedule
 * transcribed from the OFFICIAL SSS Circular No. 2024-006 table
 * (Schedule of SSS Contributions Effective January 2025, business
 * employers/employees; sss.gov.ph official table image, signed 19 Dec
 * 2024 by the SSS President/CEO; eff. the applicable month of Jan 2025).
 * No third-party summary was used; every figure below appears verbatim
 * in the circular's per-bracket table.
 *
 * Exact transcribed values:
 * - Regular SS unchanged: total 15% (EE 5% / ER 10%), MSC 5,000–35,000
 *   in 500 steps. Regular benefit/MSC computation caps at 20,000; the
 *   excess MSC (up to 35,000) belongs to MPF individual accounts.
 * - EC (EMPLOYER-ONLY): 10.00 for MSC rows 5,000 through 15,000;
 *   30.00 for MSC rows 15,500 and above (boundary rows: 14,750–15,249.99
 *   → MSC 15,000 → EC 10.00; 15,250–15,749.99 → MSC 15,500 → EC 30.00).
 * - MPF/WISP: first applies at compensation 20,250–20,749.99 (Regular
 *   MSC 20,000 + MPF MSC 500); MPF MSC steps of 500 to a max of 15,000
 *   (last row 34,750–Over → Regular 20,000 + MPF 15,000); MPF split is
 *   EE 5% / ER 10% of MPF MSC (500 → 25.00/50.00; 10,500 → 525.00/
 *   1,050.00; 15,000 → 750.00/1,500.00 — all verbatim table figures).
 *
 * SAFETY:
 * - Insert-only; v1 is NEVER edited or deleted (it stays active-status
 *   for immutability; resolution is unambiguous — same effective date,
 *   newest id wins, so v2 resolves for all dates >= 2025-01-01).
 * - Top-level regular keys are byte-identical to v1, so existing SSS
 *   calculation behavior is unchanged (the engine reads only those keys;
 *   EC/MPF objects await a future calculation phase and are never
 *   auto-posted anywhere).
 * - down() removes ONLY this row. No payroll, employee, or history table
 *   is modified; no historical recalculation occurs.
 */
return new class extends Migration
{
    private const KEY = 'statutory.sss';

    public function up(): void
    {
        $now = now()->toDateTimeString();

        DB::table('payroll_rule_configs')->insert([
            'rule_key' => self::KEY,
            'version' => 'v2',
            'effective_date' => '2025-01-01',
            'end_date' => null,
            'scope' => null,
            'status' => 'active',
            'source_reference' => 'SSS Circular No. 2024-006 (Schedule of SSS Contributions Effective January 2025, business employers/employees; sss.gov.ph official table, signed 19 Dec 2024) per RA 11199 + SSC Res. 560-s.2024',
            'payload' => json_encode([
                'rate_total' => 0.15,
                'employee_rate' => 0.05,
                'employer_rate' => 0.10,
                'msc_floor' => 5000,
                'msc_ceiling' => 35000,
                'regular_msc_ceiling' => 20000,
                'bracket_step' => 500,
                'basis' => 'monthly_salary_credit',
                'ec_excluded' => false,
                'mpf_posting_split_excluded' => false,
                'ec' => [
                    'employer_only' => true,
                    'low_amount' => 10.00,
                    'low_through_msc' => 15000,
                    'high_amount' => 30.00,
                    'high_from_msc' => 15500,
                ],
                'mpf' => [
                    'threshold_compensation' => 20250,
                    'msc_step' => 500,
                    'max_mpf_msc' => 15000,
                    'regular_cap_msc' => 20000,
                    'employee_rate' => 0.05,
                    'employer_rate' => 0.10,
                ],
            ]),
            'notes' => 'EC 10.00 for MSC rows 5000-15000, 30.00 from MSC 15500 (employer-only; boundary rows 14750-15249.99/15250-15749.99 per circular). MPF from compensation 20250, MSC steps of 500 to max 15000, split EE 5%/ER 10%. Regular SS keys identical to v1; EC/MPF objects are configuration only — no calculation integration in this phase.',
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('payroll_rule_configs')
            ->where('rule_key', self::KEY)
            ->where('version', 'v2')
            ->delete();
    }
};
