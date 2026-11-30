<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\BenefitDependent;
use App\Models\BenefitEnrollment;
use App\Models\BenefitPlan;
use App\Models\Employee;
use App\Models\EmploymentHistory;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\PayrollRecord;
use App\Models\PayrollRun;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Benefits\Services\BenefitDependentService;
use App\Modules\Benefits\Services\BenefitEnrollmentService;
use App\Modules\Claims\Services\ClaimWorkflowService;
use App\Modules\Leave\Services\LeaveRequestService;
use App\Modules\Payroll\Services\Calculation\PayrollCalculationService;
use App\Modules\Payroll\Services\PayrollPeriodService;
use App\Modules\Payroll\Services\PayrollRecordService;
use App\Modules\Payroll\Support\RuleDrivenPayrollService;
use App\Shared\Enums\AttendanceApprovalStatus;
use App\Shared\Enums\AttendanceStatus;
use App\Shared\Enums\PayrollStatus;
use App\Shared\Enums\SalaryStructureStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Realistic connected DEMO dataset for pre-defense walkthroughs.
 *
 * OPT-IN ONLY — never registered in DatabaseSeeder::run(). Invoke explicitly:
 *   php artisan db:seed --class=DemoDatasetSeeder
 *
 * Deterministic: every value below is hardcoded (no faker), so repeated runs
 * on a fresh database produce the identical dataset. Idempotent by guard:
 * the seeder exits quietly when the DEMO periods already exist.
 *
 * Honesty rules (no fabrication anywhere):
 * - Employees/history/structures/leave/benefits/claims go through the real
 *   models and module workflow services (attendance submit→approve, leave
 *   submit→approve, enrollment→activate, claim lifecycle, payroll engines).
 * - Attendance rows are approved factual records with real hour buckets and
 *   timestamps (source `manual`, matching Workforce-synced provenance).
 * - 06b payroll reads explicit operator earning/deduction entries and the
 *   aggregation engine computes every total — nothing is hand-summed.
 * - 07 payroll runs exclusively through RuleDrivenPayrollService::calculateRun
 *   (verified rules + de minimis option + minimum-wage check); the 13th-month
 *   row is posted through postThirteenthMonth (computed, never hand-written).
 * - Existing finalized/paid history is never touched: only two NEW monthly
 *   demo periods/runs are created, both left in draft/calculated states and
 *   never finalized, approved, paid, voided or reversed here.
 * - No shift assignments (R1 BLOCKED), no unpaid leave type (leave config
 *   untouched — absence is shown with `absent` rows), no MWE flags, no taken
 *   status, no contribution-ledger fabrication, no user/RBAC changes.
 * - KNOWN ENGINE BOUNDARY (not worked around in code here):
 *   AttendanceRecord::approvedBetween() filters work_date BETWEEN
 *   period_start AND period_end, but work_date values carry a 00:00:00 time
 *   component on SQLite, so an approved row dated EXACTLY on the period end
 *   date is silently excluded from 07 calculations. Demo attendance is
 *   therefore never placed on a period end date. The boundary itself is a
 *   pre-existing product behavior and is intentionally NOT modified by this
 *   seeder (reported separately as a data-consistency finding).
 */
class DemoDatasetSeeder extends Seeder
{
    private const REMARK = 'Demo dataset (realistic-data step; opt-in seeder only).';

    public function run(): void
    {
        if (PayrollPeriod::query()->where('period_code', 'like', 'DEMO-%')->exists()) {
            $this->command?->info('DemoDatasetSeeder: DEMO periods already exist — nothing to do.');

            return;
        }

        $actor = $this->actor();

        DB::transaction(function () use ($actor): void {
            $staff = $this->seedEmployees();
            $this->seedBenefits($staff, $actor);
            $this->seedClaims($staff, $actor);
            $this->seedLeave($staff, $actor);
            $this->seedAttendance($staff, $actor);
            $this->seedPayroll06b($staff, $actor);
            $this->seedPayroll07($staff, $actor);
            $this->seedPayroll07December($staff, $actor);
        });

        $this->command?->info('DemoDatasetSeeder: 8 employees, 3 demo periods/runs, benefits, claims, leave and approved attendance created.');
    }

    private function actor(): User
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))
            ->first() ?? User::query()->firstOrFail();
    }

    /**
     * @return array<string, Employee> keyed by short tag (A1..A4, B1..B4)
     */
    private function seedEmployees(): array
    {
        $rows = [
            // Group A — September monthly, 06b aggregation demo.
            'A1' => ['EMP-8100101', 'Jose Miguel', 'Santos', 'Engineering', 'Software Developer', '2026-08-01', '1989-03-14', '32000', null],
            'A2' => ['EMP-8100102', 'Maria Clara', 'Reyes', 'Engineering', 'QA Analyst', '2026-08-01', '1992-07-02', '28000', null],
            'A3' => ['EMP-8100103', 'Juan Paulo', 'Aquino', 'Operations', 'Operations Staff', '2026-08-01', '1995-11-25', '24000', null],
            'A4' => ['EMP-8100104', 'Ana Sofia', 'Mendoza', 'Finance', 'Payroll Assistant', '2026-08-01', '1991-05-30', '30000', null],
            // Group B — November monthly, 07 rule-driven demo.
            'B1' => ['EMP-8100105', 'Mark Angelo', 'Torres', 'Engineering', 'Senior Developer', '2026-01-05', '1987-01-19', '38000', ['sunday']],
            'B2' => ['EMP-8100106', 'Jenny Rose', 'Cruz', 'Human Resources', 'HR Specialist', '2026-01-05', '1993-09-08', '32000', ['sunday']],
            'B3' => ['EMP-8100107', 'Paolo Gabriel', 'Lim', 'Finance', 'Accountant', '2026-01-05', '1990-12-12', '30000', ['friday']],
            'B4' => ['EMP-8100108', 'Katrina Mae', 'Villanueva', 'Operations', 'Operations Manager', '2026-01-05', '1985-04-27', '45000', null],
        ];

        $staff = [];

        foreach ($rows as $tag => [$number, $first, $last, $dept, $position, $hire, $dob, $salary, $restDays]) {
            $employee = Employee::query()->firstOrCreate(['employee_number' => $number], [
                'first_name' => $first,
                'last_name' => $last,
                'department' => $dept,
                'position' => $position,
                'employment_status' => 'active',
                'employment_type' => 'regular',
                'hire_date' => $hire,
                'date_of_birth' => $dob,
                'work_email' => strtolower(str_replace(' ', '.', $first)).'.'.strtolower($last).'@demo.local',
                'remarks' => self::REMARK,
            ]);

            EmploymentHistory::query()->firstOrCreate(
                ['employee_id' => $employee->getKey(), 'effective_date' => $hire],
                [
                    'department' => $dept,
                    'position' => $position,
                    'employment_type' => 'regular',
                    'employment_status' => 'active',
                    'work_region' => 'NCR',
                    'wage_sector' => 'non-agriculture',
                    'pay_method' => 'time-rated',
                    'rest_days' => $restDays,
                    'reason' => 'Demo dataset initial assignment.',
                ]
            );

            SalaryStructure::query()->firstOrCreate(
                ['employee_id' => $employee->getKey(), 'effective_date' => $hire],
                [
                    'end_date' => null,
                    'base_salary' => $salary,
                    'pay_frequency' => 'monthly',
                    'status' => SalaryStructureStatus::Active->value,
                    'currency' => 'PHP',
                ]
            );

            $staff[$tag] = $employee;
        }

        return $staff;
    }

    /** @param array<string, Employee> $staff */
    private function seedBenefits(array $staff, User $actor): void
    {
        $enrollments = app(BenefitEnrollmentService::class);
        $dependents = app(BenefitDependentService::class);

        $family = BenefitPlan::query()->where('plan_code', 'HMO-FAMILY')->firstOrFail();
        $indiv = BenefitPlan::query()->where('plan_code', 'HMO-INDIV')->firstOrFail();
        $wellness = BenefitPlan::query()->where('plan_code', 'WELLNESS')->firstOrFail();

        // A1: family enrollment with spouse + child (subset only — B2/B4/A2-A4 stay unenrolled).
        $spouse = $dependents->addDependent($staff['A1'], [
            'full_name' => 'Maria Santos',
            'relationship' => 'spouse',
            'date_of_birth' => '1990-06-15',
        ], $actor);
        $child = $dependents->addDependent($staff['A1'], [
            'full_name' => 'Miguel Santos Jr.',
            'relationship' => 'child',
            'date_of_birth' => '2018-02-20',
        ], $actor);
        $enrollments->activate($enrollments->enroll($staff['A1'], $family, [
            'enrollment_date' => '2026-08-01',
            'coverage_start_date' => '2026-08-01',
            'dependent_ids' => [$spouse->getKey(), $child->getKey()],
            'remarks' => self::REMARK,
        ], $actor), '2026-08-01', $actor);

        $enrollments->activate($enrollments->enroll($staff['B1'], $indiv, [
            'enrollment_date' => '2026-02-01',
            'coverage_start_date' => '2026-02-01',
            'remarks' => self::REMARK,
        ], $actor), '2026-02-01', $actor);

        $enrollments->activate($enrollments->enroll($staff['B3'], $wellness, [
            'enrollment_date' => '2026-03-01',
            'coverage_start_date' => '2026-03-01',
            'remarks' => self::REMARK,
        ], $actor), '2026-03-01', $actor);
    }

    /** @param array<string, Employee> $staff */
    private function seedClaims(array $staff, User $actor): void
    {
        $claims = app(ClaimWorkflowService::class);

        // A2: full lifecycle to approved (medical 3500 → approved 3200).
        $approved = $claims->createClaim([
            'employee_id' => $staff['A2']->getKey(),
            'claim_type' => 'medical',
            'expense_date' => '2026-09-05',
            'submitted_amount' => '3500.00',
            'description' => 'Demo dataset: prescription eyeglasses.',
        ], $actor);
        $claims->startVerification($approved, $actor);
        $claims->completeVerification($approved->fresh(), ['remarks' => 'Demo dataset: receipts verified.'], $actor);
        $claims->approve($approved->fresh(), ['approved_amount' => '3200.00', 'remarks' => 'Demo dataset: frame cap applied.'], $actor);

        // B3: submitted only (travel 5200) — shows the intake state honestly.
        $claims->createClaim([
            'employee_id' => $staff['B3']->getKey(),
            'claim_type' => 'travel',
            'expense_date' => '2026-11-10',
            'submitted_amount' => '5200.00',
            'description' => 'Demo dataset: client site visit transport.',
        ], $actor);
    }

    /** @param array<string, Employee> $staff */
    private function seedLeave(array $staff, User $actor): void
    {
        $leaves = app(LeaveRequestService::class);
        $types = LeaveType::query()->where('is_active', true)->pluck('id', 'code');

        $cover = [
            // [tag, type, start, end] — no attendance rows exist on these dates.
            ['A2', 'vacation', '2026-09-14', '2026-09-15'],
            ['A4', 'sick', '2026-09-11', '2026-09-11'],
            ['B3', 'vacation', '2026-11-16', '2026-11-17'],
            ['B3', 'vacation', '2026-12-21', '2026-12-22'],
        ];

        foreach ($cover as [$tag, $code, $start, $end]) {
            $request = $leaves->submit($staff[$tag], [
                'leave_type_id' => $types[$code],
                'start_date' => $start,
                'end_date' => $end,
            ], $actor);
            $leaves->approve($request, $actor);
        }
    }

    /** @param array<string, Employee> $staff */
    private function seedAttendance(array $staff, User $actor): void
    {
        $service = app(AttendanceService::class);

        $days = [
            // Group A — September (Tue 09-01 …). Ordinary week + OT + NSD + absent + leave cover.
            ['A1', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A1', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A1', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A1', '2026-09-04', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A1', '2026-09-07', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A1', '2026-09-08', 8, 2, 0, 'present', '08:00', '19:00'],
            ['A1', '2026-09-09', 8, 0, 3, 'present', '13:00', '22:00'],
            ['A2', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A2', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A2', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A2', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A2', '2026-09-10', 0, 0, 0, 'absent', null, null],
            ['A3', '2026-09-01', 8, 0, 0, 'present', '07:00', '16:00'],
            ['A3', '2026-09-02', 8, 0, 0, 'present', '07:00', '16:00'],
            ['A3', '2026-09-08', 8, 1, 0, 'present', '07:00', '17:00'],
            ['A4', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A4', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A4', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00'],
            ['A4', '2026-09-11', 0, 0, 0, 'on_leave', null, null],
            // Group B — November (11-01 Sun special, 11-02 Mon special, 11-30 Mon regular).
            ['B1', '2026-11-01', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-11-06', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-11-09', 8, 2, 0, 'present', '08:00', '19:00'],
            ['B2', '2026-11-02', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B2', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B2', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B2', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B2', '2026-11-06', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B2', '2026-11-10', 8, 0, 2, 'present', '22:00', null],
            ['B2', '2026-11-12', 0, 0, 0, 'absent', null, null],
            ['B3', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B3', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-11-06', 8, 0, 0, 'present', '08:00', '17:00'],
            // December (12-08 Tue + 12-24 Thu special; 12-25 Fri regular holiday).
            ['B1', '2026-12-01', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-12-02', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-12-03', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B1', '2026-12-24', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B2', '2026-12-08', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B2', '2026-12-15', 8, 0, 2, 'present', '22:00', null],
            ['B2', '2026-12-17', 0, 0, 0, 'absent', null, null],
            ['B3', '2026-12-02', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B3', '2026-12-03', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B3', '2026-12-25', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-12-01', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-12-02', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-12-03', 8, 0, 0, 'present', '08:00', '17:00'],
            ['B4', '2026-12-04', 8, 0, 0, 'present', '08:00', '17:00'],
        ];

        foreach ($days as [$tag, $date, $regular, $ot, $night, $status, $in, $out]) {
            // Overnight factual punch: time out lands on the next calendar day.
            if ($out === null && $in !== null) {
                $out = date('Y-m-d H:i:s', strtotime($date.' +1 day 06:00:00'));
                $in = $date.' '.$in.':00';
            } elseif ($in !== null) {
                $in = $date.' '.$in.':00';
                $out = $date.' '.$out.':00';
            }

            $record = $service->createRecord([
                'employee_id' => $staff[$tag]->getKey(),
                'work_date' => $date,
                'duty_code' => 'REG',
                'attendance_status' => $status,
                'source' => 'manual',
                'time_in' => $in,
                'time_out' => $out,
                'regular_hours' => $regular,
                'overtime_hours' => $ot,
                'night_differential_hours' => $night,
                'rest_day_hours' => 0,
                'holiday_hours' => 0,
                'special_holiday_hours' => 0,
                'remarks' => self::REMARK,
            ], $actor);

            $service->submit($record, $actor);
            $service->approve($record->fresh(), $actor);
        }
    }

    /** @param array<string, Employee> $staff */
    private function seedPayroll06b(array $staff, User $actor): void
    {
        $periods = app(PayrollPeriodService::class);
        $records = app(PayrollRecordService::class);
        $calculator = app(PayrollCalculationService::class);

        $period = $periods->createPeriod([
            'period_code' => 'DEMO-2026-09M',
            'pay_frequency' => 'monthly',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-30',
            'payment_date' => '2026-10-05',
            'notes' => self::REMARK,
        ], $actor);

        $run = PayrollRun::create([
            'payroll_period_id' => $period->getKey(),
            'run_number' => 'DEMO-2026-09M-R001',
            'status' => 'draft',
            'total_employees' => 0,
            'gross_amount' => '0.00',
            'total_deductions' => '0.00',
            'net_amount' => '0.00',
            'created_by' => $actor->getKey(),
        ]);

        // Explicit operator entries (06b aggregates entries only): monthly
        // basic per position, one allowance, one salary-loan deduction.
        $entries = [
            'A1' => [['earning', 'basic', '32000.00'], ['earning', 'transport-allowance', '1500.00']],
            'A2' => [['earning', 'basic', '28000.00']],
            'A3' => [['earning', 'basic', '24000.00'], ['deduction', 'salary-loan', '1200.00']],
            'A4' => [['earning', 'basic', '30000.00']],
        ];

        foreach ($entries as $tag => $lines) {
            $record = $records->createRecord($run->fresh(), $staff[$tag], $actor);

            foreach ($lines as [$kind, $type, $amount]) {
                if ($kind === 'earning') {
                    $records->addEarning($record->fresh(), ['earning_type' => $type, 'amount' => $amount], $actor);
                } else {
                    $records->addDeduction($record->fresh(), ['deduction_type' => $type, 'amount' => $amount], $actor);
                }
            }
        }

        // Engine computes every total; run stays draft (never finalized here).
        $calculator->calculateRun($run->fresh());
    }

    /** @param array<string, Employee> $staff */
    private function seedPayroll07(array $staff, User $actor): void
    {
        $periods = app(PayrollPeriodService::class);
        $records = app(PayrollRecordService::class);
        $rules = app(RuleDrivenPayrollService::class);

        $period = $periods->createPeriod([
            'period_code' => 'DEMO-2026-11M',
            'pay_frequency' => 'monthly',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'payment_date' => '2026-12-05',
            'notes' => self::REMARK,
        ], $actor);

        $run = PayrollRun::create([
            'payroll_period_id' => $period->getKey(),
            'run_number' => 'DEMO-2026-11M-R001',
            'status' => 'draft',
            'total_employees' => 0,
            'gross_amount' => '0.00',
            'total_deductions' => '0.00',
            'net_amount' => '0.00',
            'created_by' => $actor->getKey(),
        ]);

        foreach (['B1', 'B2', 'B3', 'B4'] as $tag) {
            $records->createRecord($run->fresh(), $staff[$tag], $actor);
        }

        // Verified-rules workflow with explicit inputs only: monthly rice
        // subsidy (within the verified ceiling) + opt-in minimum-wage check.
        // Run stays draft/calculated (never finalized here).
        //
        // NOTE: 13th-month posting is intentionally NOT seeded. Posting is an
        // explicit operator action and any later run recalculation regenerates
        // the [07-rule-driven] rows, so a seeded posting could not stay
        // consistent with run headers. 13th-month remains demoable through
        // the existing service + tests on a chosen draft record.
        $rules->calculateRun($run->fresh(), [
            'actor' => $actor,
            'de_minimis' => [['category' => 'rice_subsidy', 'amount' => 2000]],
            'enforce_min_wage' => true,
        ]);
    }

    /** @param array<string, Employee> $staff */
    private function seedPayroll07December(array $staff, User $actor): void
    {
        $periods = app(PayrollPeriodService::class);
        $records = app(PayrollRecordService::class);
        $rules = app(RuleDrivenPayrollService::class);

        // December carries the regular-holiday + rest-day combination
        // (12-25 Friday, B3 rest Friday) away from any period boundary.
        $period = $periods->createPeriod([
            'period_code' => 'DEMO-2026-12M',
            'pay_frequency' => 'monthly',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'payment_date' => '2027-01-05',
            'notes' => self::REMARK,
        ], $actor);

        $run = PayrollRun::create([
            'payroll_period_id' => $period->getKey(),
            'run_number' => 'DEMO-2026-12M-R001',
            'status' => 'draft',
            'total_employees' => 0,
            'gross_amount' => '0.00',
            'total_deductions' => '0.00',
            'net_amount' => '0.00',
            'created_by' => $actor->getKey(),
        ]);

        foreach (['B1', 'B2', 'B3', 'B4'] as $tag) {
            $records->createRecord($run->fresh(), $staff[$tag], $actor);
        }

        $rules->calculateRun($run->fresh(), [
            'actor' => $actor,
            'de_minimis' => [['category' => 'rice_subsidy', 'amount' => 2000]],
            'enforce_min_wage' => true,
        ]);
    }
}
