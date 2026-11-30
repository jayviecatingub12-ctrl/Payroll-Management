<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 6B-N-A — Verified BIR de minimis benefit ceilings (insert only).
 *
 * One versioned row for the de minimis benefit categories and ceilings under
 * BIR Revenue Regulations No. 29-2025 (effective 2026-01-06). Configuration
 * only: no payroll calculation reads this key in this phase (withholding,
 * 06b aggregation and 07-rule-driven math are untouched), no employee benefit
 * records are created, and no existing allowance is classified as de minimis.
 *
 * SAFETY: insert-only; down() removes ONLY this row. No payroll, employee,
 * history, or existing rule row is modified. Pre-2026-01-06 dates resolve to
 * null (no earlier de minimis version exists), so nothing applies retroactively.
 */
return new class extends Migration
{
    private const KEY = 'tax.de_minimis';

    public function up(): void
    {
        $now = now()->toDateTimeString();

        DB::table('payroll_rule_configs')->insert([
            'rule_key' => self::KEY,
            'version' => 'v1',
            'effective_date' => '2026-01-06',
            'end_date' => null,
            'scope' => null,
            'status' => 'active',
            'source_reference' => 'BIR RR No. 29-2025',
            'payload' => json_encode([
                'basis' => 'de_minimis_ceilings',
                'currency' => 'PHP',
                'categories' => [
                    'monetized_leave_private' => [
                        'category' => 'Monetized unused vacation leave — private employees',
                        'limit' => 12,
                        'unit' => 'days',
                        'period' => 'annual',
                        'applicability' => 'private employees',
                        'conditions' => 'Unused vacation leave monetization up to the stated day limit per year.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'monetized_leave_government' => [
                        'category' => 'Monetized vacation and sick leave — government employees',
                        'applicability' => 'government employees',
                        'conditions' => 'Preserved as a separate rule definition per source; the source provides no monetary ceiling for this category, so none is stored.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'medical_cash_dependents' => [
                        'category' => 'Medical cash allowance to dependents',
                        'maximum_amount' => 2000,
                        'unit' => 'PHP',
                        'period' => 'semester',
                        'monthly_equivalent' => 333,
                        'applicability' => 'employees with qualified dependents',
                        'conditions' => 'The semester and monthly figures are equivalents of a single ceiling, not two independent annual ceilings.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'rice_subsidy' => [
                        'category' => 'Rice subsidy',
                        'maximum_amount' => 2500,
                        'unit' => 'PHP',
                        'period' => 'monthly',
                        'conditions' => 'May be provided in cash or as a qualifying rice benefit.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'uniform_clothing' => [
                        'category' => 'Uniform and clothing allowance',
                        'maximum_amount' => 8000,
                        'unit' => 'PHP',
                        'period' => 'annual',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'medical_assistance' => [
                        'category' => 'Actual medical assistance',
                        'maximum_amount' => 12000,
                        'unit' => 'PHP',
                        'period' => 'annual',
                        'conditions' => 'Qualifying medical/health-related assistance only.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'laundry' => [
                        'category' => 'Laundry allowance',
                        'maximum_amount' => 400,
                        'unit' => 'PHP',
                        'period' => 'monthly',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'achievement_awards' => [
                        'category' => 'Employee achievement awards',
                        'maximum_amount' => 12000,
                        'unit' => 'PHP',
                        'period' => 'annual',
                        'conditions' => 'The award must be under an established written plan and must not be discriminatory in favor of highly paid employees.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'christmas_gifts' => [
                        'category' => 'Christmas and major anniversary gifts',
                        'maximum_amount' => 6000,
                        'unit' => 'PHP',
                        'period' => 'annual',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'meal_allowance' => [
                        'category' => 'Daily meal allowance for overtime/night or graveyard shift',
                        'percentage' => 0.30,
                        'percentage_based' => true,
                        'basis' => 'regional_minimum_wage',
                        'unit' => 'percent_of_minimum_wage',
                        'period' => 'per qualifying work occurrence/day',
                        'qualification' => 'overtime/night/graveyard work',
                        'conditions' => 'Percentage-based rule: 30% of the applicable regional minimum wage. No fixed peso value is stored, and this rule is not connected to the MinimumWageResolver in this phase.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                    'cba_productivity' => [
                        'category' => 'CBA benefits and productivity incentive schemes',
                        'shared_group' => 'cba_productivity',
                        'annual_ceiling' => 12000,
                        'unit' => 'PHP',
                        'period' => 'taxable year',
                        'conditions' => 'CBA benefits and productivity incentives share ONE combined ceiling; they are not two separate PHP 12,000 ceilings.',
                        'source_reference' => 'BIR RR No. 29-2025',
                    ],
                ],
            ]),
            'notes' => 'De minimis benefit ceilings and conditions per BIR RR No. 29-2025 (effective 2026-01-06). Configuration only: ceilings/conditions for later withholding-integration phases; no payroll calculation reads this key in this phase.',
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('payroll_rule_configs')
            ->where('rule_key', self::KEY)
            ->where('version', 'v1')
            ->delete();
    }
};
