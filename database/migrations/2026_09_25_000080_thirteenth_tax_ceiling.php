<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 6B-F — Verified 13th-month tax-exemption ceiling (insert only).
 *
 * One versioned row for the statutory ceiling under which 13th-month pay
 * and qualifying other benefits are excluded from taxable compensation:
 * - ceiling 90000 (PHP), basis thirteenth_and_other_benefits.
 * - Source: RA 10963 (TRAIN) 13th-month/other-benefits exclusion ceiling,
 *   implemented by RR 11-2018 — the SAME already-verified TRAIN basis the
 *   project holds for statutory.bir (confirmed current for 2026 there).
 *   Effective 2018-01-01 (TRAIN effectivity).
 *
 * SAFETY: insert-only; down() removes ONLY this row. No payroll,
 * employee, history, or existing rule row is modified. The amount is read
 * only by the new pure tax-split computation; ordinary payroll math never
 * touches this key unless the explicit 13th-month APIs are invoked.
 */
return new class extends Migration
{
    private const KEY = 'thirteenth.tax_ceiling';

    public function up(): void
    {
        $now = now()->toDateTimeString();

        DB::table('payroll_rule_configs')->insert([
            'rule_key' => self::KEY,
            'version' => 'v1',
            'effective_date' => '2018-01-01',
            'end_date' => null,
            'scope' => null,
            'status' => 'active',
            'source_reference' => 'RA 10963 (TRAIN) 13th-month pay and other benefits exclusion ceiling, implemented by RR 11-2018; same verified TRAIN basis as statutory.bir (confirmed current for 2026)',
            'payload' => json_encode([
                'ceiling' => 90000,
                'basis' => 'thirteenth_and_other_benefits',
                'currency' => 'PHP',
            ]),
            'notes' => 'Qualifying 13th-month + other benefits up to the ceiling are non-taxable; any excess is taxable. Read only by the pure 13th-month tax-split computation; never auto-applied to ordinary runs.',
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
