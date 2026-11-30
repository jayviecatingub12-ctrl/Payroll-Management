<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 6A-IMPLEMENTATION — BIR official tables v2 (weekly + semi-monthly).
 *
 * Adds the verified official withholding-tax brackets from BIR RR No. 11-2018,
 * Annex E (Revised Withholding Tax Table, effective January 1, 2023 onwards):
 * - weekly_brackets: transcribed exactly from the official weekly table
 *   (NO derivation from monthly values);
 * - semi_monthly_brackets: transcribed exactly from the official
 *   semi-monthly table, REPLACING the previous monthly/2 derivation, which
 *   the Step 6A-S verification proved differs by centavos (floors
 *   10417 vs 10416.50; fixed taxes 4270.70/16770.70/91770.70 vs
 *   4270.90/16770.90/91770.90; excess bases 16667/33333/83333/333333 vs
 *   .50 variants);
 * - monthly_brackets: preserved EXACTLY (verified identical to Annex E).
 *
 * Versioning (not overwrite): v1 (effective 2023-01-01) is marked
 * `superseded` — never deleted; v2 (same effective window, higher id)
 * becomes the row the existing effective-date resolver selects. Bi-weekly
 * has NO official table (RR 11-2018 publishes daily/weekly/semi-monthly/
 * monthly only) and therefore stays unsupported — no bi-weekly values are
 * added here. MWE flag, SSS/EC/MPF, wages and all other keys untouched.
 *
 * SAFETY: one insert + one status flip on our own v1 row only. down()
 * removes v2 and restores v1 to active. No payroll table is touched.
 */
return new class extends Migration
{
    private const KEY = 'statutory.bir';

    private const V1 = 'v1';

    private const V2 = 'v2';

    public function up(): void
    {
        $now = now()->toDateTimeString();

        DB::table('payroll_rule_configs')
            ->where('rule_key', self::KEY)
            ->where('version', self::V1)
            ->update(['status' => 'superseded', 'updated_at' => $now]);

        DB::table('payroll_rule_configs')->insert([
            'rule_key' => self::KEY,
            'version' => self::V2,
            'effective_date' => '2023-01-01',
            'end_date' => null,
            'scope' => null,
            'status' => 'active',
            'source_reference' => 'BIR RR No. 11-2018, Annex E (Revised Withholding Tax Table, effective January 1, 2023 onwards; bir-cdn official PDF, extracted verbatim)',
            'payload' => json_encode([
                'schedule' => 'train_2023',
                'basis' => 'period_taxable_after_mandatory',
                'frequencies' => ['monthly', 'semi_monthly', 'weekly'],
                'monthly_brackets' => [
                    ['upto' => 20833, 'base' => 0.0, 'rate' => 0.0, 'over' => 0],
                    ['upto' => 33332, 'base' => 0.0, 'rate' => 0.15, 'over' => 20833],
                    ['upto' => 66666, 'base' => 1875.0, 'rate' => 0.20, 'over' => 33333],
                    ['upto' => 166666, 'base' => 8541.8, 'rate' => 0.25, 'over' => 66667],
                    ['upto' => 666666, 'base' => 33541.8, 'rate' => 0.30, 'over' => 166667],
                    ['upto' => null, 'base' => 183541.8, 'rate' => 0.35, 'over' => 666667],
                ],
                'semi_monthly_brackets' => [
                    ['upto' => 10417, 'base' => 0.0, 'rate' => 0.0, 'over' => 0],
                    ['upto' => 16666, 'base' => 0.0, 'rate' => 0.15, 'over' => 10417],
                    ['upto' => 33332, 'base' => 937.5, 'rate' => 0.20, 'over' => 16667],
                    ['upto' => 83332, 'base' => 4270.7, 'rate' => 0.25, 'over' => 33333],
                    ['upto' => 333332, 'base' => 16770.7, 'rate' => 0.30, 'over' => 83333],
                    ['upto' => null, 'base' => 91770.7, 'rate' => 0.35, 'over' => 333333],
                ],
                'weekly_brackets' => [
                    ['upto' => 4808, 'base' => 0.0, 'rate' => 0.0, 'over' => 0],
                    ['upto' => 7691, 'base' => 0.0, 'rate' => 0.15, 'over' => 4808],
                    ['upto' => 15384, 'base' => 432.6, 'rate' => 0.20, 'over' => 7692],
                    ['upto' => 38461, 'base' => 1971.2, 'rate' => 0.25, 'over' => 15385],
                    ['upto' => 153845, 'base' => 7740.45, 'rate' => 0.30, 'over' => 38462],
                    ['upto' => null, 'base' => 42355.65, 'rate' => 0.35, 'over' => 153846],
                ],
                'mwe_exempt' => true,
            ]),
            'notes' => 'Official Annex E tables per frequency (first matching bracket wins). No bi-weekly table exists officially — bi-weekly stays unsupported. Taxable = compensation minus EE SSS/PhilHealth/Pag-IBIG. MWE exempt flag via explicit input only.',
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('payroll_rule_configs')
            ->where('rule_key', self::KEY)
            ->where('version', self::V2)
            ->delete();

        DB::table('payroll_rule_configs')
            ->where('rule_key', self::KEY)
            ->where('version', self::V1)
            ->update(['status' => 'active', 'updated_at' => now()->toDateTimeString()]);
    }
};
