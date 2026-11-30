<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STEP 34 — Verified payroll rule configuration data (insert only).
 *
 * Inserts the FIRST rule rows into payroll_rule_configs. Every value below
 * was verified against an authoritative source during Step 4 (see
 * source_reference on each row). No textbook, photo, or guessed values.
 *
 * Source verification matrix (all sources live-checked September 2026):
 * - Labor-standards rates/windows ......... Labor Code Arts. 83/86/87/91-94,
 *   DOLE-BWC Handbook on Workers' Statutory Monetary Benefits (2024 Ed.,
 *   via NWPC official PDF), confirmed current by DOLE Labor Advisory
 *   No. 13, s. 2026 and PMAP Circular 2026-028 (Proclamation 1006 pay rules).
 * - Daily-rate factors .................... DOLE-BWC Handbook Sec. D-E (EEMR).
 * - 13th month ............................ PD 851 + Revised Guidelines
 *   1987-11-16 + DOLE 13th-month guidelines (BWC Handbook p.41;
 *   LA-18-21; RO3 LA-16-25).
 * - SSS ................................... SSS Circular No. 2024-006
 *   (effective 2025-01-01) per RA 11199 + SSC Res. 560-s.2024 (sss.gov.ph).
 *   EC/MPF posting split excluded (employer-paid / posting-only).
 * - PhilHealth ............................ Advisory No. 2025-0002 per
 *   RA 11223 (UHC); 5% confirmed for 2026 (PIA 2026-05-14, final UHC step).
 * - Pag-IBIG .............................. HDMF Circular No. 460
 *   (effective 2024-02) per RA 9679.
 * - BIR withholding ....................... RA 10963 (TRAIN) revised tables
 *   effective 2023-01-01 per RR 11-2018 (confirmed current for 2026).
 * - 2026 holiday calendar ................. Proclamation No. 1006, s. 2025
 *   (signed 2025-09-03; PCO/PNA official text). Eid dates excluded —
 *   separate lunar proclamations, still pending at insert time.
 *
 * DELIBERATELY NOT INSERTED (STOP conditions — reported, structure ready):
 * - wage.minimum .......................... no employee region/sector exists
 *   in the project (Employee has no region/location/schedule fields) and
 *   NCR orders are in flux (NCR-27 litigated; NCR-28 effective 2026-09-26).
 * - wage.piece_rate ....................... no piece-rate worker identifier
 *   exists in project data.
 *
 * SAFETY: insert-only; no existing table touched; down() removes ONLY the
 * rows inserted here (matched by rule_key + version), never anything else.
 */
return new class extends Migration
{
    private const VERSION = 'v1';

    public function up(): void
    {
        $now = now()->toDateTimeString();

        $rows = [
            // A. Basic pay / rate rules — DOLE-BWC Handbook (EEMR factors).
            // Single general row with per-schedule factors: the schedule scope
            // is supplied by the caller (project has no roster yet), so the
            // factor map keeps UNIQUE(rule_key, version) intact.
            $this->row('basic.daily_divisor', '2024-01-01', null, ['factors' => ['schedule:monthly-paid' => 365, 'schedule:6day' => 313, 'schedule:5day' => 261, 'schedule:everyday' => 395]], 'DOLE-BWC Handbook on Workers Statutory Monetary Benefits (2024 Ed., Sec. D-E, EEMR factors; NWPC official text) — factors 365 / 313 / 261 / 395', 'Annualized monthly salary divided by paid days in a year. 305/253 variants (special days unpaid) not configured.'),
            $this->row('basic.hourly_divisor', '2024-01-01', null, ['divisor' => 8], 'Labor Code Art. 83 (normal hours of work: 8 hours a day); DOLE-BWC Handbook', 'Hourly rate = daily rate / 8. Overtime and premiums build on this figure.'),

            // B. Work-day pay rules — first-8-hours multipliers of basic daily rate.
            $this->row('workday.ordinary', '2024-01-01', null, ['multiplier' => 1.0], 'Labor Code Arts. 91-94; confirmed by DOLE Labor Advisory No. 13, s. 2026 (PIA 2026-08-18)', 'Ordinary working day, first 8 hours: 100% of basic daily rate.'),
            $this->row('workday.rest', '2024-01-01', null, ['multiplier' => 1.3], 'Labor Code Art. 93; confirmed by DOLE Labor Advisory No. 13, s. 2026', 'Scheduled rest day worked, first 8 hours: 130%.'),
            $this->row('workday.special', '2024-01-01', null, ['multiplier' => 1.3], 'Labor Code; confirmed by DOLE Labor Advisory No. 13, s. 2026 (Aug 21 special day: +30% for first 8 hours)', 'Special (non-working) day worked, first 8 hours: 130%. Unworked: no-work-no-pay (0 additional).'),
            $this->row('workday.special_rest', '2024-01-01', null, ['multiplier' => 1.5], 'Labor Code; confirmed by DOLE Labor Advisory No. 13, s. 2026 (special day on rest day: 150%)', 'Special day falling on scheduled rest day, worked, first 8 hours: 150%.'),
            $this->row('workday.holiday', '2024-01-01', null, ['multiplier' => 2.0], 'Labor Code Art. 94; confirmed by PMAP Circular 2026-028 and DOLE Labor Advisory No. 13, s. 2026 (regular holiday worked: 200%)', 'Regular holiday worked, first 8 hours: 200%. Eligible unworked regular holiday: 100% (daily-paid scopes only; monthly-paid factor-365 already includes it).'),
            $this->row('workday.holiday_rest', '2024-01-01', null, ['multiplier' => 2.6], 'Labor Code; confirmed by DOLE Labor Advisory No. 13, s. 2026 and PMAP Circular 2026-028 (holiday on rest day: 200% x 130% = 260%)', 'Regular holiday falling on scheduled rest day, worked, first 8 hours: 260%.'),

            // C. Overtime rules — multipliers of the applicable (day-class) hourly rate.
            $this->row('overtime.threshold', '2024-01-01', null, ['hours' => 8], 'Labor Code Art. 83/87 (8-hour normal workday; work beyond 8 hours is overtime)', 'Overtime = work beyond 8 hours in a workday. Attendance buckets already separate regular vs overtime hours; this row documents the threshold.'),
            $this->row('overtime.normal', '2024-01-01', null, ['multiplier' => 1.25], 'Labor Code Art. 87 (regular wage + at least 25%)', 'Ordinary-day overtime: 125% of basic hourly rate.'),
            $this->row('overtime.rest', '2024-01-01', null, ['multiplier' => 1.69], 'Labor Code (day rate + at least 30%: 1.3 x 1.3 = 169%); confirmed by DOLE advisory pattern', 'Rest-day overtime: 169% of basic hourly rate.'),
            $this->row('overtime.special', '2024-01-01', null, ['multiplier' => 1.69], 'Labor Code (day rate + at least 30%: 1.3 x 1.3 = 169%)', 'Special-day overtime: 169% of basic hourly rate.'),
            $this->row('overtime.holiday', '2024-01-01', null, ['multiplier' => 2.6], 'Labor Code; confirmed by DOLE Labor Advisory No. 13, s. 2026 and PMAP Circular 2026-028 (hourly rate on holiday x 200% x 130%)', 'Regular-holiday overtime: 260% of basic hourly rate (338% when the holiday is also a rest day — computed as 2.6 x 1.3 by the engine).'),

            // D. Night shift differential rules.
            $this->row('nsd.window', '2024-01-01', null, ['start' => '22:00', 'end' => '06:00'], 'Labor Code Art. 86 (night shift differential for work between 10pm and 6am)', 'NSD window. Attendance night_differential_hours bucket is the factual input; the window documents it.'),
            $this->row('nsd.ordinary', '2024-01-01', null, ['rate' => 0.10], 'Labor Code Art. 86 (not less than 10% of regular wage for each night hour)', 'NSD: +10% of the applicable hourly rate.'),
            $this->row('nsd.rest', '2024-01-01', null, ['rate' => 0.10], 'Labor Code Art. 86; DOLE-BWC stacking (10% on top of the applicable day rate)', 'NSD on rest-day rate: +10% of the rest-day hourly rate (143% total on first-8 rest hours).'),
            $this->row('nsd.special', '2024-01-01', null, ['rate' => 0.10], 'Labor Code Art. 86; DOLE-BWC stacking', 'NSD on special-day rate: +10% of the special-day hourly rate.'),
            $this->row('nsd.holiday', '2024-01-01', null, ['rate' => 0.10], 'Labor Code Art. 86; DOLE-BWC stacking (e.g. holiday night: 220%)', 'NSD on regular-holiday rate: +10% of the holiday hourly rate.'),
            $this->row('nsd.overtime_combo', '2024-01-01', null, ['method' => 'multiplicative', 'applies_to' => 'ot_inclusive_hourly_rate'], 'Labor Code Arts. 86-87; DOLE-BWC stacking (e.g. ordinary night OT: 1 x 1.1 x 1.25 = 137.5%)', 'When overtime falls inside the night window, NSD stacks multiplicatively on the OT-inclusive hourly rate. Overlap hours must be supplied explicitly (buckets cannot express overlap).'),

            // E. 13th month rules — PD 851 contract (kept separate from ordinary runs).
            $this->row('thirteenth.includes', '1975-12-16', null, ['basis' => 'basic_salary_earned'], 'PD 851; Revised Guidelines 1987-11-16; DOLE-BWC Handbook p.41', 'Only basic salary earned for services rendered counts (leave-credit payouts excluded).'),
            $this->row('thirteenth.excludes', '1975-12-16', null, ['items' => ['allowances', 'cola', 'overtime_pay', 'premium_pay', 'night_differential', 'holiday_pay', 'rest_day_pay', 'profit_sharing', 'unused_leave_cash', 'bonuses_not_integrated', 'reimbursements']], 'PD 851 Supplementary Rules (Ople); DOLE-BWC Handbook p.41; DOLE 13th-month guidelines', 'Earnings not part of basic salary are excluded unless expressly integrated by law/CBA/policy.'),
            $this->row('thirteenth.period', '1975-12-16', null, ['accrual' => 'calendar_year', 'start_month' => 1, 'end_month' => 12], 'PD 851 (calendar-year basis)', 'Accrual window is the calendar year.'),
            $this->row('thirteenth.divisor', '1975-12-16', null, ['value' => 12], 'PD 851 (1/12 of total basic salary earned within the calendar year)', '13th month = total basic salary earned in the year / 12.'),
            $this->row('thirteenth.eligibility', '1975-12-16', null, ['coverage' => 'rank_and_file_private', 'min_service_months' => 1, 'prorated' => true, 'deadline' => '12-24', 'piece_rate_covered' => true], 'PD 851 + DOLE guidelines (all rank-and-file incl. piece-rate/task workers with >=1 month service; pro-rata; payable on/before Dec 24)', 'Managerial employees excluded. Piece-rate workers covered on total basic earnings — posting still requires verified worker classification.'),

            // F. Statutory rules.
            $this->row('statutory.sss', '2025-01-01', null, ['rate_total' => 0.15, 'employee_rate' => 0.05, 'employer_rate' => 0.10, 'msc_floor' => 5000, 'msc_ceiling' => 35000, 'bracket_step' => 500, 'basis' => 'monthly_salary_credit', 'ec_excluded' => true, 'mpf_posting_split_excluded' => true], 'SSS Circular No. 2024-006 (effective 2025-01-01) per RA 11199 + SSC Res. 560-s.2024 (sss.gov.ph)', 'MSC derived in 500 steps, clamped 5000-35000. EE=5% x MSC, ER=10% x MSC. EC (employer-paid) and MPF posting split excluded — MPF affects posting only, never EE/ER totals.'),
            $this->row('statutory.philhealth', '2025-01-01', null, ['rate' => 0.05, 'employee_share' => 0.5, 'employer_share' => 0.5, 'floor' => 10000, 'ceiling' => 100000, 'basis' => 'monthly_basic_salary'], 'PhilHealth Advisory No. 2025-0002 per RA 11223 (UHC); 5% confirmed for 2026 (PIA 2026-05-14, final UHC step)', 'Premium = 5% x clamp(monthly basic, 10000, 100000), split 50/50.'),
            $this->row('statutory.pagibig', '2024-02-01', null, ['tiers' => [['max' => 1500, 'employee_rate' => 0.01, 'employer_rate' => 0.02], ['max' => 10000, 'employee_rate' => 0.02, 'employer_rate' => 0.02]], 'fund_cap' => 10000, 'max_share' => 200, 'basis' => 'monthly_compensation'], 'HDMF Circular No. 460 (effective 2024-02) per RA 9679', '<=1500: EE 1% / ER 2%. Above: 2%/2% on actual salary capped at fund salary 10000 (max 200 per side).'),
            $this->row('statutory.bir', '2023-01-01', null, ['schedule' => 'train_2023', 'basis' => 'period_taxable_after_mandatory', 'frequencies' => ['monthly', 'semi_monthly'], 'monthly_brackets' => [['upto' => 20833, 'base' => 0.0, 'rate' => 0.0, 'over' => 0], ['upto' => 33332, 'base' => 0.0, 'rate' => 0.15, 'over' => 20833], ['upto' => 66666, 'base' => 1875.0, 'rate' => 0.20, 'over' => 33333], ['upto' => 166666, 'base' => 8541.8, 'rate' => 0.25, 'over' => 66667], ['upto' => 666666, 'base' => 33541.8, 'rate' => 0.30, 'over' => 166667], ['upto' => null, 'base' => 183541.8, 'rate' => 0.35, 'over' => 666667]], 'mwe_exempt' => true], 'RA 10963 (TRAIN) revised withholding tables effective 2023-01-01 per RR 11-2018 (confirmed current for 2026)', 'Monthly table shown; semi-monthly = monthly/2. Taxable = compensation minus EE SSS/PhilHealth/Pag-IBIG. MWE exempt flag supported via explicit input (auto-detection needs min-wage resolution). Other frequencies unsupported in this version.'),

            // H. Holiday calendar 2026.
            $this->row('holiday.calendar', '2025-09-03', null, ['proclamation' => 'No. 1006, s. 2025', 'regular' => ['2026-01-01', '2026-04-02', '2026-04-03', '2026-04-09', '2026-05-01', '2026-06-12', '2026-08-31', '2026-11-30', '2026-12-25', '2026-12-30'], 'special' => ['2026-02-17', '2026-04-04', '2026-08-21', '2026-11-01', '2026-11-02', '2026-12-08', '2026-12-24', '2026-12-31'], 'special_working' => ['2026-02-25'], 'eid_pending' => true], 'Proclamation No. 1006, s. 2025 (signed 2025-09-03; PCO/PNA official text)', '2026 nationwide calendar. Special working day = ordinary. Eidul Fitr/Adha excluded — separate lunar proclamations pending at insert time.'),
        ];

        foreach ($rows as $row) {
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
            DB::table('payroll_rule_configs')->insert($row);
        }
    }

    public function down(): void
    {
        DB::table('payroll_rule_configs')
            ->where('version', self::VERSION)
            ->whereIn('rule_key', [
                'basic.daily_divisor', 'basic.hourly_divisor',
                'workday.ordinary', 'workday.rest', 'workday.special',
                'workday.special_rest', 'workday.holiday', 'workday.holiday_rest',
                'overtime.threshold', 'overtime.normal', 'overtime.rest',
                'overtime.special', 'overtime.holiday',
                'nsd.window', 'nsd.ordinary', 'nsd.rest', 'nsd.special',
                'nsd.holiday', 'nsd.overtime_combo',
                'thirteenth.includes', 'thirteenth.excludes', 'thirteenth.period',
                'thirteenth.divisor', 'thirteenth.eligibility',
                'statutory.sss', 'statutory.philhealth', 'statutory.pagibig', 'statutory.bir',
                'holiday.calendar',
            ])
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function row(string $key, string $effective, ?string $scope, array $payload, string $source, string $notes): array
    {
        return [
            'rule_key' => $key,
            'version' => self::VERSION,
            'effective_date' => $effective,
            'end_date' => null,
            'scope' => $scope,
            'status' => 'active',
            'source_reference' => $source,
            'payload' => json_encode($payload),
            'notes' => $notes,
            'created_by' => null,
        ];
    }
};
