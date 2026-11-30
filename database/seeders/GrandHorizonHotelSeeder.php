<?php

namespace Database\Seeders;

use App\Models\BenefitPlan;
use App\Models\CompensationBand;
use App\Models\Employee;
use App\Models\EmploymentHistory;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Benefits\Services\BenefitDependentService;
use App\Modules\Benefits\Services\BenefitEnrollmentService;
use App\Modules\Benefits\Services\BenefitPlanService;
use App\Modules\Leave\Services\LeaveRequestService;
use App\Modules\Payroll\Services\PayrollPeriodService;
use App\Modules\Payroll\Services\PayrollRecordService;
use App\Modules\Payroll\Services\PayrollRunService;
use App\Modules\Payroll\Support\RuleDrivenPayrollService;
use App\Shared\Enums\PayrollStatus;
use App\Shared\Enums\SalaryStructureStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Hotel and restaurant operations — realistic 20-employee dataset.
 *
 * OPT-IN ONLY — never registered in DatabaseSeeder::run(). Invoke explicitly:
 *   php artisan db:seed --class=GrandHorizonHotelSeeder
 *
 * Employee records only for a hotel and restaurant organization (no company
 * entity is created; the system has no companies table). All names, emails
 * and phones are fictional.
 *
 * Deterministic (no faker) + idempotent by guard: exits quietly when the
 * GH payroll period already exists.
 *
 * Honesty rules (no fabrication anywhere):
 * - Employees/history/structures go through the real models with the same
 *   conventions as DemoDatasetSeeder (firstOrCreate on natural keys).
 * - Salary bands are reference ranges only (compensation_bands); actual pay
 *   lives in salary_structures. Every salary sits inside its band.
 * - Salary floor validated against the verified NCR-28 minimum (755/day
 *   non-agriculture => monthly*12/365 >= 755, i.e. monthly >= 22,962.50);
 *   entry salaries were set at/above 23,000 for this reason instead of
 *   blindly applying the 15k-20k planning reference.
 * - Leave goes through LeaveRequestService submit->approve; attendance goes
 *   through AttendanceService create->submit->approve with factual hour
 *   buckets (source `manual`). Only approved rows exist here.
 * - Benefits go through BenefitPlanService (firstOrCreate convention) and
 *   BenefitEnrollmentService enroll->activate with dependents.
 * - Payroll runs EXCLUSIVELY through RuleDrivenPayrollService::calculateRun
 *   ("Calculate with Verified Rules") with enforce_min_wage=true. No basic,
 *   overtime, holiday, night-differential, SSS/EC/MPF, PhilHealth, Pag-IBIG,
 *   withholding-tax, contribution or net-pay amount is hardcoded anywhere.
 * - The run is approved + finalized (released) so payslips and released
 *   payroll reports can be verified. Nothing is paid/voided/reversed here.
 * - No attendance is placed on the period end date (2026-11-30), a known
 *   pre-existing engine boundary documented in DemoDatasetSeeder.
 * - No users, roles, rules, leave types or migrations are modified. The
 *   existing Super Admin / Manager role are untouched.
 */
class GrandHorizonHotelSeeder extends Seeder
{
    private const PERIOD_CODE = 'GH-2026-11M';

    private const REMARK = 'Hotel and restaurant operations dataset (opt-in seeder only).';

    public function run(): void
    {
        if (PayrollPeriod::query()->where('period_code', self::PERIOD_CODE)->exists()) {
            $this->command?->info('GrandHorizonHotelSeeder: GH period already exists — nothing to do.');

            return;
        }

        $actor = $this->actor();

        DB::transaction(function () use ($actor): void {
            $staff = $this->seedEmployees();
            $this->seedBenefitPlans($actor);
            $this->seedBenefits($staff, $actor);
            $this->seedLeave($staff, $actor);
            $this->seedAttendance($staff, $actor);
            $this->seedPayroll($staff, $actor);
        });

        $this->command?->info('GrandHorizonHotelSeeder: 20 employees, bands, benefits, leave, attendance and one verified payroll run created.');
    }

    private function actor(): User
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))
            ->first() ?? User::query()->firstOrFail();
    }

    /**
     * @return array<string, Employee> keyed by employee number (GH-0001..GH-0020)
     */
    private function seedEmployees(): array
    {
        // [number, first, last, department, position, hire, dob, salary, type, restDays, grade, bandMin, bandMid, bandMax]
        $rows = [
            ['GH-0001', 'Roberto', 'Dela Cruz', 'Executive Management', 'General Manager', '2019-03-01', '1975-06-12', '120000', 'regular', ['saturday', 'sunday'], 'GH-EX1', '100000', '120000', '150000'],
            ['GH-0002', 'Maria Lourdes', 'Aquino Santos', 'Executive Management', 'Hotel Manager', '2020-07-15', '1980-02-28', '85000', 'regular', ['saturday', 'sunday'], 'GH-EX2', '70000', '85000', '100000'],
            ['GH-0003', 'Jose Rafael', 'Mendoza Torres', 'Front Office', 'Front Office Manager', '2021-01-10', '1985-11-03', '55000', 'regular', ['sunday', 'monday'], 'GH-M3', '45000', '55000', '65000'],
            ['GH-0004', 'Anna Katrina', 'Reyes Villanueva', 'Front Office', 'Front Desk Agent', '2023-06-01', '1995-04-17', '26000', 'regular', ['tuesday', 'wednesday'], 'GH-S2', '23000', '26000', '30000'],
            ['GH-0005', 'Mark Joseph', 'Cruz Lim', 'Front Office', 'Concierge', '2024-02-01', '1997-09-25', '24500', 'regular', ['monday', 'tuesday'], 'GH-S1', '23000', '25000', '28000'],
            ['GH-0006', 'Rosa Elena', 'Garcia Fernandez', 'Housekeeping', 'Housekeeping Supervisor', '2020-11-01', '1988-12-08', '34000', 'regular', ['sunday'], 'GH-SV2', '28000', '34000', '40000'],
            ['GH-0007', 'Jenny Mae', 'Dela Pena Ramos', 'Housekeeping', 'Housekeeping Attendant', '2024-08-15', '1998-05-30', '23500', 'regular', ['friday'], 'GH-E2', '23000', '25000', '27000'],
            ['GH-0008', 'Paolo Miguel', 'Santos Ocampo', 'Food and Beverage', 'Restaurant Manager', '2021-05-01', '1986-07-19', '52000', 'regular', ['sunday', 'monday'], 'GH-M3', '42000', '52000', '62000'],
            ['GH-0009', 'Carla Isabel', 'Navarro Gonzales', 'Food and Beverage', 'Restaurant Supervisor', '2022-03-15', '1992-01-22', '33000', 'regular', ['monday'], 'GH-SV2', '27000', '33000', '39000'],
            ['GH-0010', 'Kevin Aaron', 'Bautista Castillo', 'Food and Beverage', 'Waiter/Server', '2024-05-01', '1999-08-11', '24000', 'regular', ['tuesday'], 'GH-E2', '23000', '25000', '28000'],
            ['GH-0011', 'Ricardo Tomas', 'Villaroel Cruz', 'Kitchen', 'Executive Chef', '2020-02-01', '1982-10-05', '62000', 'regular', ['sunday', 'monday'], 'GH-M4', '50000', '62000', '75000'],
            ['GH-0012', 'Daniel Victor', 'Ramos Aquino', 'Kitchen', 'Cook', '2022-09-01', '1990-06-14', '28000', 'regular', ['wednesday'], 'GH-S2', '23000', '28000', '32000'],
            ['GH-0013', 'Joshua Miguel', 'Torres Reyes', 'Kitchen', 'Kitchen Helper', '2025-06-01', '2001-03-27', '23500', 'contractual', ['thursday'], 'GH-E1', '23000', '24000', '26000'],
            ['GH-0014', 'Sofia Marie', 'Lim Garcia', 'Finance and Accounting', 'Accountant', '2021-08-01', '1989-04-02', '38000', 'regular', ['saturday', 'sunday'], 'GH-S3', '30000', '38000', '45000'],
            ['GH-0015', 'Miguel Andres', 'Cruz Mendoza', 'Human Resources', 'HR Officer', '2022-06-01', '1993-12-16', '32000', 'regular', ['saturday', 'sunday'], 'GH-S3', '26000', '32000', '38000'],
            ['GH-0016', 'Angela Rose', 'Fernandez Lopez', 'Sales and Marketing', 'Sales Officer', '2023-01-15', '1994-07-07', '30000', 'regular', ['saturday', 'sunday'], 'GH-S3', '25000', '30000', '36000'],
            ['GH-0017', 'Eduardo Jose', 'Ramos Santos', 'Engineering and Maintenance', 'Maintenance Technician', '2022-11-01', '1991-09-09', '27000', 'regular', ['sunday'], 'GH-S2', '23000', '27000', '31000'],
            ['GH-0018', 'Jonathan Paul', 'Aquino Reyes', 'Information Technology', 'IT Manager', '2020-05-01', '1984-03-21', '58000', 'regular', ['saturday', 'sunday'], 'GH-M4', '45000', '58000', '70000'],
            ['GH-0019', 'Rafael Miguel', 'Dela Rosa Cruz', 'Information Technology', 'Systems Administrator', '2022-04-01', '1990-11-13', '42000', 'regular', ['saturday', 'sunday'], 'GH-S4', '34000', '42000', '50000'],
            ['GH-0020', 'Nicole Andrea', 'Torres Garcia', 'Information Technology', 'IT Support Specialist', '2026-06-01', '1996-05-20', '31000', 'probationary', ['saturday', 'sunday'], 'GH-S3', '25000', '31000', '37000'],
        ];

        $staff = [];
        $seq = 0;

        foreach ($rows as [$number, $first, $last, $dept, $position, $hire, $dob, $salary, $type, $restDays, $grade, $min, $mid, $max]) {
            $seq++;
            $email = strtolower(str_replace(' ', '', $first)).'.'.strtolower(str_replace(' ', '', $last)).'@hotelstaff.local';

            $employee = Employee::query()->firstOrCreate(['employee_number' => $number], [
                'first_name' => $first,
                'last_name' => $last,
                'department' => $dept,
                'position' => $position,
                'employment_status' => 'active',
                'employment_type' => $type,
                'hire_date' => $hire,
                'date_of_birth' => $dob,
                'work_email' => $email,
                'phone' => '+63 917 100 '.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'remarks' => self::REMARK,
            ]);

            EmploymentHistory::query()->firstOrCreate(
                ['employee_id' => $employee->getKey(), 'effective_date' => $hire],
                [
                    'department' => $dept,
                    'position' => $position,
                    'employment_type' => $type,
                    'employment_status' => 'active',
                    'work_region' => 'NCR',
                    'wage_sector' => 'non-agriculture',
                    'pay_method' => 'time-rated',
                    'rest_days' => $restDays,
                    'reason' => 'Initial hotel assignment.',
                    'remarks' => self::REMARK,
                ]
            );

            CompensationBand::query()->firstOrCreate(
                ['position' => $position, 'department' => $dept],
                [
                    'grade_level' => $grade,
                    'min_salary' => $min,
                    'midpoint_salary' => $mid,
                    'max_salary' => $max,
                    'currency' => 'PHP',
                    'effective_date' => '2026-01-01',
                    'is_active' => true,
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

            $staff[$number] = $employee;
        }

        return $staff;
    }

    private function seedBenefitPlans(User $actor): void
    {
        $plans = app(BenefitPlanService::class);

        $rows = [
            [
                'plan_code' => 'GH-HMO-FAMILY',
                'plan_name' => 'Hotel Family HMO Coverage',
                'plan_type' => 'hmo',
                'entitlement_type' => 'amount',
                'entitlement_amount' => '150000.00',
                'entitlement_period' => 'annual',
                'provider' => 'Fictional HealthCare Inc.',
                'coverage_level' => 'family',
                'maximum_coverage_amount' => '150000.00',
                'employee_contribution_amount' => '500.00',
                'employer_contribution_amount' => '2500.00',
                'description' => self::REMARK,
                'effective_date' => '2026-01-01',
            ],
            [
                'plan_code' => 'GH-HMO-INDIV',
                'plan_name' => 'Hotel Individual HMO Coverage',
                'plan_type' => 'hmo',
                'entitlement_type' => 'amount',
                'entitlement_amount' => '100000.00',
                'entitlement_period' => 'annual',
                'provider' => 'Fictional HealthCare Inc.',
                'coverage_level' => 'individual',
                'maximum_coverage_amount' => '100000.00',
                'employee_contribution_amount' => '300.00',
                'employer_contribution_amount' => '1500.00',
                'description' => self::REMARK,
                'effective_date' => '2026-01-01',
            ],
            [
                'plan_code' => 'GH-WELLNESS',
                'plan_name' => 'Hotel Staff Wellness Allowance',
                'plan_type' => 'wellness',
                'entitlement_type' => 'amount',
                'entitlement_amount' => '10000.00',
                'entitlement_period' => 'annual',
                'provider' => 'Staff Wellness Program',
                'coverage_level' => 'individual',
                'maximum_coverage_amount' => '10000.00',
                'employee_contribution_amount' => '0.00',
                'employer_contribution_amount' => '0.00',
                'description' => self::REMARK,
                'effective_date' => '2026-01-01',
            ],
        ];

        foreach ($rows as $row) {
            if (! BenefitPlan::query()->where('plan_code', $row['plan_code'])->exists()) {
                $plans->createPlan($row, $actor);
            }
        }
    }

    /** @param array<string, Employee> $staff */
    private function seedBenefits(array $staff, User $actor): void
    {
        $enrollments = app(BenefitEnrollmentService::class);
        $dependents = app(BenefitDependentService::class);

        $family = BenefitPlan::query()->where('plan_code', 'GH-HMO-FAMILY')->firstOrFail();
        $indiv = BenefitPlan::query()->where('plan_code', 'GH-HMO-INDIV')->firstOrFail();
        $wellness = BenefitPlan::query()->where('plan_code', 'GH-WELLNESS')->firstOrFail();

        // Family enrollments with dependents (managers).
        $familyGroups = [
            'GH-0001' => [['Liza Dela Cruz', 'spouse', '1978-09-14'], ['Rico Dela Cruz', 'child', '2008-05-02']],
            'GH-0008' => [['Jenny Ocampo', 'spouse', '1988-02-11'], ['Lia Ocampo', 'child', '2015-07-19']],
            'GH-0011' => [['Nadia Villaroel', 'spouse', '1985-12-01']],
        ];

        foreach ($familyGroups as $number => $members) {
            $ids = [];

            foreach ($members as [$name, $relation, $dob]) {
                $ids[] = $dependents->addDependent($staff[$number], [
                    'full_name' => $name,
                    'relationship' => $relation,
                    'date_of_birth' => $dob,
                ], $actor)->getKey();
            }

            $enrollments->activate($enrollments->enroll($staff[$number], $family, [
                'enrollment_date' => '2026-02-01',
                'coverage_start_date' => '2026-02-01',
                'dependent_ids' => $ids,
                'remarks' => self::REMARK,
            ], $actor), '2026-02-01', $actor);
        }

        // Individual HMO enrollments (supervisors, specialists, skilled staff).
        foreach (['GH-0003', 'GH-0006', 'GH-0012', 'GH-0014', 'GH-0015', 'GH-0018', 'GH-0019'] as $number) {
            $enrollments->activate($enrollments->enroll($staff[$number], $indiv, [
                'enrollment_date' => '2026-02-01',
                'coverage_start_date' => '2026-02-01',
                'remarks' => self::REMARK,
            ], $actor), '2026-02-01', $actor);
        }

        // Wellness allowance (front-line staff).
        foreach (['GH-0004', 'GH-0010', 'GH-0016'] as $number) {
            $enrollments->activate($enrollments->enroll($staff[$number], $wellness, [
                'enrollment_date' => '2026-03-01',
                'coverage_start_date' => '2026-03-01',
                'remarks' => self::REMARK,
            ], $actor), '2026-03-01', $actor);
        }
    }

    /** @param array<string, Employee> $staff */
    private function seedLeave(array $staff, User $actor): void
    {
        $leaves = app(LeaveRequestService::class);
        $types = LeaveType::query()->where('is_active', true)->pluck('id', 'code');

        // [employee, type, start, end] — matching on_leave attendance rows exist for each.
        $cover = [
            ['GH-0009', 'vacation', '2026-11-16', '2026-11-17'],
            ['GH-0016', 'sick', '2026-11-19', '2026-11-19'],
        ];

        foreach ($cover as [$number, $code, $start, $end]) {
            $request = $leaves->submit($staff[$number], [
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

        // [employee, date, regular, ot, night, status, in, out, lateMinutes]
        // Day classification (regular/special/rest) is resolved by the engine
        // from the holiday calendar + rest-day schedules; hour buckets stay
        // factual here. Nothing is placed on 2026-11-30 (engine boundary).
        $days = [
            // Executive Management — weekday office pattern, no extras for GM.
            ['GH-0001', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-11-18', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-11-13', 8, 1.5, 0, 'present', '08:00', '18:30', 0],
            // Front Office — 24/7 coverage, special-holiday presence, OT, night, absence.
            ['GH-0003', '2026-11-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-11-09', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0003', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-11-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-11-06', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-11-07', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-11-09', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0004', '2026-11-17', 8, 0, 2, 'present', '14:00', '23:00', 0],
            ['GH-0004', '2026-11-18', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-11-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-11-06', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-11-07', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-11-10', 8, 0, 3, 'present', '22:00', null, 0],
            ['GH-0005', '2026-11-18', 0, 0, 0, 'absent', null, null, 0],
            // Housekeeping — special-holiday presence, one tardiness.
            ['GH-0006', '2026-11-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-11-06', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-11-07', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0007', '2026-11-01', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-11-03', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-11-04', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-11-05', 8, 0, 0, 'late', '07:20', '16:00', 20],
            ['GH-0007', '2026-11-06', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-11-07', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-11-12', 8, 0, 0, 'present', '07:00', '16:00', 0],
            // Food and Beverage — weekend service, OT, paid leave, one absence.
            ['GH-0008', '2026-11-02', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-11-04', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-11-05', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-11-06', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-11-07', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-11-10', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-11-12', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-11-03', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-11-04', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-11-05', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-11-10', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-11-11', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-11-12', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-11-16', 0, 0, 0, 'on_leave', null, null, 0],
            ['GH-0009', '2026-11-17', 0, 0, 0, 'on_leave', null, null, 0],
            ['GH-0010', '2026-11-01', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-11-04', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-11-05', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-11-06', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-11-07', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-11-12', 0, 0, 0, 'absent', null, null, 0],
            ['GH-0010', '2026-11-21', 8, 1.5, 0, 'present', '09:00', '18:30', 0],
            // Kitchen — early shifts, special-holiday presence, OT, one tardiness.
            ['GH-0011', '2026-11-03', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-11-04', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-11-05', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-11-06', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-11-07', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-11-10', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-11-11', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-11-01', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-11-04', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-11-05', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-11-06', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-11-10', 8, 0, 0, 'late', '06:10', '15:00', 10],
            ['GH-0012', '2026-11-13', 8, 3, 0, 'present', '06:00', '18:00', 0],
            ['GH-0013', '2026-11-03', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-11-04', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-11-05', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-11-06', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-11-07', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-11-11', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-11-12', 8, 0, 0, 'present', '06:00', '15:00', 0],
            // Finance, HR, Sales — weekday pattern with OT, tardiness, sick leave.
            ['GH-0014', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-11-13', 8, 1.5, 0, 'present', '08:00', '18:30', 0],
            ['GH-0014', '2026-11-20', 8, 1, 0, 'present', '08:00', '18:00', 0],
            ['GH-0015', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-11-06', 8, 0, 0, 'late', '08:15', '17:00', 15],
            ['GH-0015', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-11-19', 0, 0, 0, 'on_leave', null, null, 0],
            // Engineering — special-holiday presence, OT, overnight work.
            ['GH-0017', '2026-11-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-11-06', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-11-20', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0017', '2026-11-24', 8, 0, 4, 'present', '22:00', null, 0],
            ['GH-0017', '2026-11-25', 8, 0, 0, 'present', '08:00', '17:00', 0],
            // IT — weekday pattern, OT, one Saturday rest-day shift.
            ['GH-0018', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-11-18', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0019', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-11-14', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-11-18', 8, 0, 0, 'present', '08:00', '17:00', 0],
        ];

        foreach ($days as [$number, $date, $regular, $ot, $night, $status, $in, $out, $late]) {
            // Overnight factual punch: time out lands on the next calendar day.
            if ($out === null && $in !== null) {
                $out = date('Y-m-d H:i:s', strtotime($date.' +1 day 06:00:00'));
                $in = $date.' '.$in.':00';
            } elseif ($in !== null) {
                $in = $date.' '.$in.':00';
                $out = $date.' '.$out.':00';
            }

            $record = $service->createRecord([
                'employee_id' => $staff[$number]->getKey(),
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
                'late_minutes' => $late,
                'remarks' => self::REMARK,
            ], $actor);

            $service->submit($record, $actor);
            $service->approve($record->fresh(), $actor);
        }
    }

    /** @param array<string, Employee> $staff */
    private function seedPayroll(array $staff, User $actor): void
    {
        $periods = app(PayrollPeriodService::class);
        $runs = app(PayrollRunService::class);
        $records = app(PayrollRecordService::class);
        $rules = app(RuleDrivenPayrollService::class);

        $period = $periods->createPeriod([
            'period_code' => self::PERIOD_CODE,
            'pay_frequency' => 'monthly',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'payment_date' => '2026-12-05',
            'notes' => self::REMARK,
        ], $actor);

        $run = $runs->createRun($period, $actor);

        foreach ($staff as $employee) {
            $records->createRecord($run->fresh(), $employee, $actor);
        }

        // Verified-rules workflow ("Calculate with Verified Rules"): every
        // peso below is derived by the engine from compensation + approved
        // attendance + verified rule configuration, with the opt-in
        // minimum-wage check. No de minimis inputs for this run.
        $rules->calculateRun($run->fresh(), [
            'actor' => $actor,
            'schedule' => 'schedule:monthly-paid',
            'enforce_min_wage' => true,
        ]);

        // Released so payslips and released-payroll reports verify.
        $runs->transition($run->fresh(), PayrollStatus::Approved, $actor, [
            'remarks' => 'November 2026 payroll reviewed and approved.',
        ]);
        $runs->transition($run->fresh(), PayrollStatus::Finalized, $actor, [
            'remarks' => 'November 2026 payroll finalized for release.',
        ]);
    }
}
