<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Leave\Services\LeaveRequestService;
use App\Modules\Payroll\Services\PayrollPeriodService;
use App\Modules\Payroll\Services\PayrollRecordService;
use App\Modules\Payroll\Services\PayrollRunService;
use App\Modules\Payroll\Support\RuleDrivenPayrollService;
use App\Shared\Enums\PayrollStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * September 2026 working payroll for the existing 20 hotel/restaurant records.
 *
 * OPT-IN ONLY — never registered in DatabaseSeeder::run(). Invoke explicitly:
 *   php artisan db:seed --class=GrandHorizonSeptember2026Seeder
 *
 * Scope (read the guards before reusing):
 * - Reuses the existing 20 employees (GH-0001..GH-0020), departments,
 *   positions, employment histories, compensation structures, salary bands
 *   and benefits WITHOUT modification.
 * - Creates ONLY: September leave requests, September attendance rows, one
 *   September monthly period (GH-2026-09M, payment 2026-10-05), one run,
 *   20 payroll records, and the verified-rule calculation.
 * - The finalized November 2026 run (GH-2026-11M-R001) is NEVER touched:
 *   no recalculation, no transition, no delete. It stays as history.
 * - September 2026 has no regular/special holidays in the verified
 *   calendar (v2), so variation comes from OT / night work / tardiness /
 *   paid leave / unpaid absence / rest-day shifts — with NEW patterns per
 *   employee, never copied from November.
 * - Payroll runs EXCLUSIVELY through RuleDrivenPayrollService::calculateRun
 *   with enforce_min_wage=true. No amount is hardcoded anywhere.
 * - The run is approved + finalized (released) so September payslips and
 *   released reports verify; November remains untouched history.
 * - No attendance is placed on the period end date (2026-09-30), a known
 *   pre-existing engine boundary documented in DemoDatasetSeeder.
 */
class GrandHorizonSeptember2026Seeder extends Seeder
{
    private const PERIOD_CODE = 'GH-2026-09M';

    private const REMARK = 'Hotel and restaurant operations dataset (opt-in seeder only).';

    public function run(): void
    {
        if (PayrollPeriod::query()->where('period_code', self::PERIOD_CODE)->exists()) {
            $this->command?->info('GrandHorizonSeptember2026Seeder: September period already exists — nothing to do.');

            return;
        }

        if (Employee::query()->where('employee_number', 'like', 'GH-%')->count() !== 20) {
            $this->command?->error('GrandHorizonSeptember2026Seeder: expected exactly 20 GH employees — aborting.');

            return;
        }

        $actor = $this->actor();

        DB::transaction(function () use ($actor): void {
            $staff = Employee::query()->where('employee_number', 'like', 'GH-%')->get()->keyBy('employee_number');
            $this->seedLeave($staff, $actor);
            $this->seedAttendance($staff, $actor);
            $this->seedPayroll($staff, $actor);
        });

        $this->command?->info('GrandHorizonSeptember2026Seeder: September leave, attendance and verified payroll run created; November history untouched.');
    }

    private function actor(): User
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))
            ->first() ?? User::query()->firstOrFail();
    }

    /** @param \Illuminate\Support\Collection<string, Employee> $staff */
    private function seedLeave($staff, User $actor): void
    {
        $leaves = app(LeaveRequestService::class);
        $types = LeaveType::query()->where('is_active', true)->pluck('id', 'code');

        // [employee, type, start, end] — matching on_leave attendance rows exist for each.
        $cover = [
            ['GH-0007', 'sick', '2026-09-10', '2026-09-10'],
            ['GH-0009', 'vacation', '2026-09-14', '2026-09-15'],
            ['GH-0016', 'vacation', '2026-09-24', '2026-09-25'],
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

    /** @param \Illuminate\Support\Collection<string, Employee> $staff */
    private function seedAttendance($staff, User $actor): void
    {
        $service = app(AttendanceService::class);

        // [employee, date, regular, ot, night, status, in, out, lateMinutes]
        // September 2026: no calendar holidays; rest-day/weekend premiums come
        // from each employee's own schedule. Patterns are new (not November).
        $days = [
            // Executive Management — weekday office; Hotel Manager picks up OT.
            ['GH-0001', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-09-07', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-09-15', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-09-21', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-09-22', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0001', '2026-09-28', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-09-08', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0002', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-09-14', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-09-21', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0002', '2026-09-22', 8, 0, 0, 'present', '08:00', '17:00', 0],
            // Front Office — 24/7 coverage, weekend presence, night, OT, absence.
            ['GH-0003', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-09-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-09-08', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0003', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-09-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0003', '2026-09-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-09-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-09-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-09-07', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-09-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-09-16', 8, 0, 2, 'present', '14:00', '23:00', 0],
            ['GH-0004', '2026-09-17', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0004', '2026-09-18', 8, 1, 0, 'present', '08:00', '18:00', 0],
            ['GH-0005', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-09-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-09-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-09-11', 8, 0, 3, 'present', '22:00', null, 0],
            ['GH-0005', '2026-09-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0005', '2026-09-16', 0, 0, 0, 'absent', null, null, 0],
            // Housekeeping — Saturday coverage, sick leave, tardiness.
            ['GH-0006', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-09-04', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-09-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0006', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0007', '2026-09-01', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-09-02', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-09-03', 8, 0, 0, 'late', '07:15', '16:00', 15],
            ['GH-0007', '2026-09-04', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-09-05', 8, 0, 0, 'present', '07:00', '16:00', 0],
            ['GH-0007', '2026-09-10', 0, 0, 0, 'on_leave', null, null, 0],
            ['GH-0007', '2026-09-11', 8, 0, 0, 'present', '07:00', '16:00', 0],
            // Food and Beverage — weekend service, OT, vacation leave, absence.
            ['GH-0008', '2026-09-01', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-09-02', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-09-03', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-09-04', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-09-05', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-09-09', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0008', '2026-09-10', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-09-01', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-09-02', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-09-03', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-09-04', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-09-08', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-09-09', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0009', '2026-09-14', 0, 0, 0, 'on_leave', null, null, 0],
            ['GH-0009', '2026-09-15', 0, 0, 0, 'on_leave', null, null, 0],
            ['GH-0010', '2026-09-02', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-09-03', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-09-04', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-09-05', 8, 0, 0, 'present', '09:00', '18:00', 0],
            ['GH-0010', '2026-09-17', 0, 0, 0, 'absent', null, null, 0],
            ['GH-0010', '2026-09-19', 8, 1.5, 0, 'present', '09:00', '18:30', 0],
            ['GH-0010', '2026-09-23', 8, 0, 0, 'present', '09:00', '18:00', 0],
            // Kitchen — early shifts, OT, tardiness, one unpaid absence.
            ['GH-0011', '2026-09-01', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-09-02', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-09-03', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-09-04', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-09-05', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-09-08', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0011', '2026-09-09', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-09-02', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-09-03', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-09-04', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0012', '2026-09-09', 8, 0, 0, 'late', '06:10', '15:00', 10],
            ['GH-0012', '2026-09-18', 8, 2.5, 0, 'present', '06:00', '17:30', 0],
            ['GH-0012', '2026-09-22', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-09-01', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-09-02', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-09-03', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-09-04', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-09-05', 8, 0, 0, 'present', '06:00', '15:00', 0],
            ['GH-0013', '2026-09-24', 0, 0, 0, 'absent', null, null, 0],
            ['GH-0013', '2026-09-25', 8, 0, 0, 'present', '06:00', '15:00', 0],
            // Finance, HR, Sales — weekday pattern with OT, tardiness, vacation.
            ['GH-0014', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-09-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-09-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0014', '2026-09-25', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0014', '2026-09-28', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-09-07', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0015', '2026-09-14', 8, 0, 0, 'late', '08:25', '17:00', 25],
            ['GH-0015', '2026-09-15', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-11', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0016', '2026-09-24', 0, 0, 0, 'on_leave', null, null, 0],
            ['GH-0016', '2026-09-25', 0, 0, 0, 'on_leave', null, null, 0],
            // Engineering — Saturday coverage, OT, overnight work.
            ['GH-0017', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-09-04', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0017', '2026-09-05', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0017', '2026-09-25', 8, 0, 4, 'present', '22:00', null, 0],
            ['GH-0017', '2026-09-26', 8, 0, 0, 'present', '08:00', '17:00', 0],
            // IT — weekday pattern, OT, one Saturday rest-day shift.
            ['GH-0018', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-09-09', 8, 2, 0, 'present', '08:00', '19:00', 0],
            ['GH-0018', '2026-09-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-09-14', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0018', '2026-09-15', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0019', '2026-09-14', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-01', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-02', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-03', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-08', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-09', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-10', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-14', 8, 0, 0, 'present', '08:00', '17:00', 0],
            ['GH-0020', '2026-09-21', 8, 0, 0, 'present', '08:00', '17:00', 0],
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

    /** @param \Illuminate\Support\Collection<string, Employee> $staff */
    private function seedPayroll($staff, User $actor): void
    {
        $periods = app(PayrollPeriodService::class);
        $runs = app(PayrollRunService::class);
        $records = app(PayrollRecordService::class);
        $rules = app(RuleDrivenPayrollService::class);

        $period = $periods->createPeriod([
            'period_code' => self::PERIOD_CODE,
            'pay_frequency' => 'monthly',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-30',
            'payment_date' => '2026-10-05',
            'notes' => self::REMARK,
        ], $actor);

        $run = $runs->createRun($period, $actor);

        foreach ($staff as $employee) {
            $records->createRecord($run->fresh(), $employee, $actor);
        }

        // Verified-rules workflow ("Calculate with Verified Rules"): every
        // peso below is derived by the engine from compensation + approved
        // September attendance + verified rule configuration, with the
        // opt-in minimum-wage check. No de minimis inputs for this run.
        $rules->calculateRun($run->fresh(), [
            'actor' => $actor,
            'schedule' => 'schedule:monthly-paid',
            'enforce_min_wage' => true,
        ]);

        // Released so September payslips and released-payroll reports verify.
        // November history is never touched here.
        $runs->transition($run->fresh(), PayrollStatus::Approved, $actor, [
            'remarks' => 'September 2026 payroll reviewed and approved.',
        ]);
        $runs->transition($run->fresh(), PayrollStatus::Finalized, $actor, [
            'remarks' => 'September 2026 payroll finalized for release.',
        ]);
    }
}
