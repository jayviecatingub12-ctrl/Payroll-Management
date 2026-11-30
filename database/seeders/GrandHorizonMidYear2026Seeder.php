<?php

namespace Database\Seeders;

use App\Models\CompensationBudget;
use App\Models\CompensationScenario;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Modules\Analytics\MachineLearning\Services\PayrollAnomalyService;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Benefits\Services\BenefitEnrollmentService;
use App\Modules\Claims\Services\ClaimDocumentStorageService;
use App\Modules\Claims\Services\ClaimWorkflowService;
use App\Modules\Compensation\Services\CompensationBudgetService;
use App\Modules\Compensation\Services\CompensationScenarioService;
use App\Modules\Compensation\Services\CompensationService;
use App\Modules\Leave\Services\LeaveRequestService;
use App\Modules\Payroll\Services\PayrollPeriodService;
use App\Modules\Payroll\Services\PayrollRecordService;
use App\Modules\Payroll\Services\PayrollRunService;
use App\Modules\Payroll\Support\RuleDrivenPayrollService;
use App\Shared\Enums\PayrollStatus;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Mid-year 2026 working payroll for the existing 20 hotel/restaurant records.
 *
 * OPT-IN ONLY — never registered in DatabaseSeeder::run(). Invoke explicitly:
 *   php artisan db:seed --class=GrandHorizonMidYear2026Seeder
 *
 * Scope (read the guards before reusing):
 * - Reuses the existing 20 employees (GH-0001..GH-0020), departments,
 *   positions, employment histories, compensation structures, salary bands
 *   and benefits WITHOUT modification. No new employees, no new company.
 * - Creates ONLY, per month (June/July/August 2026): leave requests,
 *   attendance rows, one monthly period (GH-2026-06M/07M/08M), one run,
 *   20 payroll records, and the verified-rule calculation. September and
 *   November 2026 history are NEVER touched: no recalculation, no
 *   transition, no delete.
 * - The three months are consecutive and do not overlap any existing
 *   finalized period. Each month is skipped independently when its period
 *   code already exists (safe re-runs).
 * - Holiday coverage comes from the verified calendar v2: June has regular
 *   holiday 06-12, July has none, August has special holiday 08-21 and
 *   regular holiday 08-31. July additionally carries a run-wide rice-subsidy
 *   de minimis input (explicit opt-in list, same shape as DemoDatasetSeeder).
 * - Payroll runs EXCLUSIVELY through RuleDrivenPayrollService::calculateRun
 *   with enforce_min_wage=true. No amount is hardcoded anywhere: every peso
 *   is derived by the engine from compensation + approved attendance +
 *   verified rule configuration.
 * - Attendance patterns are generated per employee per month from a seeded
 *   RNG (deterministic: same input always yields the same rows) plus
 *   explicit monthly overlays (leave cover, unpaid absence, holiday work,
 *   late arrivals, overtime and night highlights). Months are meaningfully
 *   different; no two employees share the same pattern.
 * - No attendance is placed on any period end date (06-30, 07-31, 08-31),
 *   a known pre-existing engine boundary documented in DemoDatasetSeeder.
 * - Claims: one full lifecycle to paid (June, with receipt document), one
 *   verified+approved (July), one submitted (August) — through the real
 *   ClaimWorkflowService. One 2026 company budget + one F&B planning
 *   scenario through the real compensation services. One advisory anomaly
 *   scan of the August run (released-only baseline; writes detection ledger
 *   + audit only, never payroll).
 */
class GrandHorizonMidYear2026Seeder extends Seeder
{
    private const REMARK = 'Hotel and restaurant operations dataset (opt-in mid-year seeder only).';

    /** @var array<string, array<string, mixed>> */
    private const MONTHS = [
        'GH-2026-06M' => [
            'start' => '2026-06-01', 'end' => '2026-06-30', 'payment' => '2026-07-06',
            'de_minimis' => null,
        ],
        'GH-2026-07M' => [
            'start' => '2026-07-01', 'end' => '2026-07-31', 'payment' => '2026-08-05',
            'de_minimis' => [['category' => 'rice_subsidy', 'amount' => 2000]],
        ],
        'GH-2026-08M' => [
            'start' => '2026-08-01', 'end' => '2026-08-31', 'payment' => '2026-09-07',
            'de_minimis' => null,
        ],
    ];

    /** @var array<string, string> */
    private const ROLE_OF = [
        'GH-0001' => 'office', 'GH-0002' => 'office',
        'GH-0003' => 'front', 'GH-0004' => 'front', 'GH-0005' => 'front',
        'GH-0006' => 'house', 'GH-0007' => 'house',
        'GH-0008' => 'fnb', 'GH-0009' => 'fnb', 'GH-0010' => 'fnb',
        'GH-0011' => 'kitchen', 'GH-0012' => 'kitchen', 'GH-0013' => 'kitchen',
        'GH-0014' => 'office', 'GH-0015' => 'office', 'GH-0016' => 'office',
        'GH-0017' => 'eng',
        'GH-0018' => 'office', 'GH-0019' => 'office', 'GH-0020' => 'office',
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const SHIFT_OF = [
        'office' => ['08:00', '17:00'],
        'front' => ['08:00', '17:00'],
        'house' => ['07:00', '16:00'],
        'fnb' => ['09:00', '18:00'],
        'kitchen' => ['06:00', '15:00'],
        'eng' => ['08:00', '17:00'],
    ];

    /** @var array<string, float> weekend-day inclusion probability by role */
    private const WEEKEND_PROB = [
        'office' => 0.12, 'front' => 0.55, 'house' => 0.50,
        'fnb' => 0.60, 'kitchen' => 0.55, 'eng' => 0.30,
    ];

    public function run(): void
    {
        if (Employee::query()->where('employee_number', 'like', 'GH-%')->count() !== 20) {
            $this->command?->error('GrandHorizonMidYear2026Seeder: expected exactly 20 GH employees — aborting.');

            return;
        }

        if ($this->midYearInputsExist()) {
            $this->command?->error('GrandHorizonMidYear2026Seeder: June–August 2026 already holds attendance/leave — aborting to protect history.');

            return;
        }

        $actor = $this->actor();
        $staff = Employee::query()->where('employee_number', 'like', 'GH-%')->get()->keyBy('employee_number');

        foreach (array_keys(self::MONTHS) as $code) {
            if (PayrollPeriod::query()->where('period_code', $code)->exists()) {
                $this->command?->info("GrandHorizonMidYear2026Seeder: {$code} already exists — skipping that month.");
                continue;
            }

            DB::transaction(function () use ($code, $staff, $actor): void {
                $this->seedLeave($code, $staff, $actor);
                $this->seedAttendance($code, $staff, $actor);
                $this->seedPayroll($code, $staff, $actor);
            });

            $this->command?->info("GrandHorizonMidYear2026Seeder: {$code} leave, attendance and verified payroll run created.");
        }

        $this->seedClaims($staff, $actor);
        $this->seedPlanning($actor);
        $this->scanAnomalies($actor);

        $this->command?->info('GrandHorizonMidYear2026Seeder: claims, planning and anomaly scan complete; September/November history untouched.');
    }

    private function actor(): User
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))
            ->first() ?? User::query()->firstOrFail();
    }

    private function midYearInputsExist(): bool
    {
        $attendance = \App\Models\AttendanceRecord::query()
            ->whereBetween('work_date', ['2026-06-01', '2026-08-31'])
            ->exists();
        $leave = \App\Models\LeaveRequest::query()
            ->where(function ($q): void {
                $q->whereBetween('start_date', ['2026-06-01', '2026-08-31'])
                    ->orWhereBetween('end_date', ['2026-06-01', '2026-08-31']);
            })
            ->exists();

        return $attendance || $leave;
    }

    // ------------------------------------------------------------------
    // Leave (approved cover matches on_leave attendance rows below).
    // ------------------------------------------------------------------

    /** @param \Illuminate\Support\Collection<string, Employee> $staff */
    private function seedLeave(string $code, $staff, User $actor): void
    {
        $leaves = app(LeaveRequestService::class);
        $types = LeaveType::query()->where('is_active', true)->pluck('id', 'code');

        // [employee, type, start, end] — varied people, types and months.
        $cover = match ($code) {
            'GH-2026-06M' => [
                ['GH-0004', 'vacation', '2026-06-08', '2026-06-09'],
                ['GH-0012', 'sick', '2026-06-18', '2026-06-18'],
            ],
            'GH-2026-07M' => [
                ['GH-0008', 'vacation', '2026-07-13', '2026-07-14'],
                ['GH-0015', 'sick', '2026-07-22', '2026-07-22'],
            ],
            default => [
                ['GH-0006', 'vacation', '2026-08-10', '2026-08-11'],
                ['GH-0019', 'sick', '2026-08-19', '2026-08-19'],
            ],
        };

        foreach ($cover as [$number, $type, $start, $end]) {
            $request = $leaves->submit($staff[$number], [
                'leave_type_id' => $types[$type],
                'start_date' => $start,
                'end_date' => $end,
            ], $actor);
            $leaves->approve($request, $actor);
        }
    }

    // ------------------------------------------------------------------
    // Attendance: deterministic per-employee patterns + monthly overlays.
    // ------------------------------------------------------------------

    /** @param \Illuminate\Support\Collection<string, Employee> $staff */
    private function seedAttendance(string $code, $staff, User $actor): void
    {
        $service = app(AttendanceService::class);

        foreach ($staff as $number => $employee) {
            foreach ($this->rowsFor($code, $number) as [$date, $regular, $ot, $night, $status, $in, $out, $late]) {
                if ($out === null && $in !== null) {
                    $out = date('Y-m-d H:i:s', strtotime($date.' +1 day 06:00:00'));
                    $in = $date.' '.$in.':00';
                } elseif ($in !== null) {
                    $in = $date.' '.$in.':00';
                    $out = $date.' '.$out.':00';
                }

                $record = $service->createRecord([
                    'employee_id' => $employee->getKey(),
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
    }

    /**
     * Build [date, regular, ot, night, status, in, out, late] rows for one
     * employee in one month: explicit overlays first, then seeded fill.
     *
     * @return list<array{0: string, 1: int|float, 2: int|float, 3: int|float, 4: string, 5: ?string, 6: ?string, 7: int}>
     */
    private function rowsFor(string $code, string $number): array
    {
        $month = self::MONTHS[$code];
        $role = self::ROLE_OF[$number];
        [$baseIn, $baseOut] = self::SHIFT_OF[$role];

        $rows = [];
        $used = [];

        $put = function (string $date, $reg, $ot, $night, string $status, ?string $in, ?string $out, int $late) use (&$rows, &$used): void {
            if (isset($used[$date])) {
                return;
            }
            $used[$date] = true;
            $rows[] = [$date, $reg, $ot, $night, $status, $in, $out, $late];
        };

        // 1. Leave cover → on_leave rows (0 hours, no punches).
        foreach ($this->leaveDates($code, $number) as $date) {
            $put($date, 0, 0, 0, 'on_leave', null, null, 0);
        }

        // 2. Unpaid absence → absent rows (0 hours, ordinary weekdays).
        foreach ($this->absentDates($code, $number) as $date) {
            $put($date, 0, 0, 0, 'absent', null, null, 0);
        }

        // 3. Holiday / highlight rows (explicit, exact).
        foreach ($this->highlightRows($code, $number) as [$date, $reg, $ot, $night, $status, $in, $out, $late]) {
            $put($date, $reg, $ot, $night, $status, $in, $out, $late);
        }

        // 4. Seeded fill to 8 rows: weekdays first, then role weekends.
        mt_srand(crc32($code.':'.$number));
        $target = 8;
        $need = $target - count($rows);

        $start = Carbon::parse($month['start']);
        $end = Carbon::parse($month['end']);
        $weekdays = [];
        $weekends = [];
        for ($day = $start->copy(); $day->lt($end); $day->addDay()) {
            $date = $day->format('Y-m-d');
            if (isset($used[$date])) {
                continue;
            }
            if ($day->isWeekend()) {
                $weekends[] = $date;
            } else {
                $weekdays[] = $date;
            }
        }

        // Deterministic shuffle.
        for ($i = count($weekdays) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$weekdays[$i], $weekdays[$j]] = [$weekdays[$j], $weekdays[$i]];
        }

        $picked = array_slice($weekdays, 0, max(0, $need));
        $need -= count($picked);

        // Role-based weekend coverage for the remainder.
        $weekendPicks = [];
        if ($need > 0) {
            for ($i = count($weekends) - 1; $i > 0; $i--) {
                $j = mt_rand(0, $i);
                [$weekends[$i], $weekends[$j]] = [$weekends[$j], $weekends[$i]];
            }
            foreach ($weekends as $date) {
                if ($need <= 0) {
                    break;
                }
                if ((mt_rand() / mt_getrandmax()) < self::WEEKEND_PROB[$role]) {
                    $weekendPicks[] = $date;
                    $need--;
                }
            }
            // Guarantee ops roles get weekend presence when still short.
            foreach ($weekends as $date) {
                if ($need <= 0 || in_array($date, $weekendPicks, true)) {
                    continue;
                }
                if (in_array($role, ['front', 'house', 'fnb', 'kitchen', 'eng'], true)) {
                    $weekendPicks[] = $date;
                    $need--;
                    break;
                }
            }
        }

        $fillDates = array_merge($picked, $weekendPicks);

        // Seeded character: one OT day, one late day, one evening/night day
        // (ops roles) — never touching overlay dates.
        $otHours = [1, 1.5, 2, 2.5, 3];
        $lateMins = [5, 10, 15, 20, 25, 30];
        $otDate = $fillDates !== [] && (mt_rand() / mt_getrandmax()) < ($role === 'office' ? 0.45 : 0.60)
            ? $fillDates[array_rand($fillDates)] : null;
        $lateDate = null;
        foreach ($fillDates as $date) {
            if ($date !== $otDate && Carbon::parse($date)->isWeekday() && (mt_rand() / mt_getrandmax()) < 0.22) {
                $lateDate = $date;
                break;
            }
        }
        $nightDate = null;
        if (in_array($role, ['front', 'fnb', 'eng'], true)) {
            foreach ($fillDates as $date) {
                if ($date !== $otDate && $date !== $lateDate && (mt_rand() / mt_getrandmax()) < 0.28) {
                    $nightDate = $date;
                    break;
                }
            }
        }

        foreach ($fillDates as $date) {
            if ($date === $nightDate) {
                $put($date, 8, 0, 2, 'present', '14:00', '23:00', 0);
            } elseif ($date === $otDate) {
                $ot = $otHours[array_rand($otHours)];
                $put($date, 8, $ot, 0, 'present', $baseIn, $this->addHours($baseOut, $ot), 0);
            } elseif ($date === $lateDate) {
                $late = $lateMins[array_rand($lateMins)];
                $put($date, 8, 0, 0, 'late', $this->addMinutes($baseIn, $late), $baseOut, $late);
            } else {
                $put($date, 8, 0, 0, 'present', $baseIn, $baseOut, 0);
            }
        }

        usort($rows, static fn ($a, $b): int => strcmp($a[0], $b[0]));

        return $rows;
    }

    /** @return list<string> */
    private function leaveDates(string $code, string $number): array
    {
        return match ($code) {
            'GH-2026-06M' => match ($number) {
                'GH-0004' => ['2026-06-08', '2026-06-09'],
                'GH-0012' => ['2026-06-18'],
                default => [],
            },
            'GH-2026-07M' => match ($number) {
                'GH-0008' => ['2026-07-13', '2026-07-14'],
                'GH-0015' => ['2026-07-22'],
                default => [],
            },
            default => match ($number) {
                'GH-0006' => ['2026-08-10', '2026-08-11'],
                'GH-0019' => ['2026-08-19'],
                default => [],
            },
        };
    }

    /** @return list<string> */
    private function absentDates(string $code, string $number): array
    {
        return match ($code) {
            'GH-2026-06M' => match ($number) {
                'GH-0005' => ['2026-06-16'],
                'GH-0013' => ['2026-06-25'],
                default => [],
            },
            'GH-2026-07M' => match ($number) {
                'GH-0010' => ['2026-07-09'],
                'GH-0003' => ['2026-07-28'],
                default => [],
            },
            default => match ($number) {
                'GH-0007' => ['2026-08-06'],
                'GH-0017' => ['2026-08-27'],
                default => [],
            },
        };
    }

    /**
     * Explicit monthly highlights: holiday work, late arrivals, overtime and
     * night shifts that differentiate each month.
     *
     * @return list<array{0: string, 1: int|float, 2: int|float, 3: int|float, 4: string, 5: ?string, 6: ?string, 7: int}>
     */
    private function highlightRows(string $code, string $number): array
    {
        // June: Independence Day (regular holiday 06-12, Friday) skeleton
        // crews + month-end overtime + overnight maintenance/concierge.
        if ($code === 'GH-2026-06M') {
            return match ($number) {
                'GH-0002' => [['2026-06-05', 8, 2, 0, 'present', '08:00', '19:00', 0]],
                'GH-0003' => [['2026-06-12', 8, 2, 0, 'present', '08:00', '19:00', 0]],
                'GH-0004' => [['2026-06-12', 8, 0, 0, 'present', '08:00', '17:00', 0]],
                'GH-0005' => [
                    ['2026-06-12', 8, 0, 2, 'present', '14:00', '23:00', 0],
                    ['2026-06-19', 8, 0, 4, 'present', '22:00', null, 0],
                ],
                'GH-0007' => [['2026-06-04', 8, 0, 0, 'late', '07:15', '16:00', 15]],
                'GH-0008' => [['2026-06-06', 8, 2, 0, 'present', '09:00', '20:00', 0]],
                'GH-0009' => [['2026-06-23', 8, 0, 0, 'late', '09:10', '18:00', 10]],
                'GH-0010' => [['2026-06-12', 8, 1.5, 0, 'present', '09:00', '19:30', 0]],
                'GH-0011' => [['2026-06-19', 8, 2, 0, 'present', '06:00', '17:00', 0]],
                'GH-0012' => [['2026-06-12', 8, 0, 0, 'present', '06:00', '15:00', 0]],
                'GH-0014' => [['2026-06-26', 8, 2.5, 0, 'present', '08:00', '19:30', 0]],
                'GH-0015' => [['2026-06-11', 8, 0, 0, 'late', '08:25', '17:00', 25]],
                'GH-0017' => [
                    ['2026-06-12', 8, 0, 0, 'present', '08:00', '17:00', 0],
                    ['2026-06-20', 8, 0, 4, 'present', '22:00', null, 0],
                ],
                'GH-0018' => [['2026-06-10', 8, 2, 0, 'present', '08:00', '19:00', 0]],
                default => [],
            };
        }

        // July: peak occupancy, no holidays — wide overtime, evening service,
        // weekend coverage and different late arrivals.
        if ($code === 'GH-2026-07M') {
            return match ($number) {
                'GH-0001' => [['2026-07-03', 8, 2, 0, 'present', '08:00', '19:00', 0]],
                'GH-0004' => [
                    ['2026-07-07', 8, 0, 0, 'late', '08:20', '17:00', 20],
                    ['2026-07-17', 8, 0, 2, 'present', '14:00', '23:00', 0],
                ],
                'GH-0005' => [['2026-07-24', 8, 0, 4, 'present', '22:00', null, 0]],
                'GH-0006' => [['2026-07-11', 8, 2, 0, 'present', '07:00', '18:00', 0]],
                'GH-0009' => [['2026-07-18', 8, 2.5, 0, 'present', '09:00', '20:30', 0]],
                'GH-0010' => [['2026-07-25', 8, 0, 2, 'present', '14:00', '23:00', 0]],
                'GH-0012' => [['2026-07-16', 8, 0, 0, 'late', '06:10', '15:00', 10]],
                'GH-0013' => [['2026-07-24', 8, 2, 0, 'present', '06:00', '17:00', 0]],
                'GH-0016' => [['2026-07-30', 8, 1.5, 0, 'present', '08:00', '18:30', 0]],
                'GH-0019' => [['2026-07-25', 8, 3, 0, 'present', '08:00', '20:00', 0]],
                'GH-0020' => [['2026-07-29', 8, 0, 0, 'late', '08:15', '17:00', 15]],
                default => [],
            };
        }

        // August: Ninoy Aquino Day (special holiday 08-21, Friday) worked by
        // operations + month-end close overtime + night audit coverage.
        // 08-31 is a regular holiday but also the period end date, so no
        // attendance is placed on it (engine boundary).
        return match ($number) {
            'GH-0002' => [['2026-08-07', 8, 2, 0, 'present', '08:00', '19:00', 0]],
            'GH-0003' => [['2026-08-21', 8, 0, 0, 'present', '08:00', '17:00', 0]],
            'GH-0004' => [
                ['2026-08-21', 8, 1, 0, 'present', '08:00', '18:00', 0],
                ['2026-08-29', 8, 0, 2, 'present', '14:00', '23:00', 0],
            ],
            'GH-0005' => [['2026-08-15', 8, 0, 4, 'present', '22:00', null, 0]],
            'GH-0008' => [['2026-08-21', 8, 0, 0, 'present', '09:00', '18:00', 0]],
            'GH-0009' => [
                ['2026-08-05', 8, 0, 0, 'late', '09:10', '18:00', 10],
                ['2026-08-21', 8, 2, 0, 'present', '09:00', '20:00', 0],
            ],
            'GH-0011' => [['2026-08-21', 8, 0, 0, 'present', '06:00', '15:00', 0]],
            'GH-0012' => [['2026-08-21', 8, 1, 0, 'present', '06:00', '16:00', 0]],
            'GH-0013' => [['2026-08-26', 8, 0, 0, 'late', '06:15', '15:00', 15]],
            'GH-0014' => [['2026-08-28', 8, 3, 0, 'present', '08:00', '20:00', 0]],
            'GH-0015' => [['2026-08-14', 8, 1.5, 0, 'present', '08:00', '18:30', 0]],
            'GH-0017' => [['2026-08-08', 8, 0, 4, 'present', '22:00', null, 0]],
            'GH-0018' => [['2026-08-22', 8, 2, 0, 'present', '08:00', '19:00', 0]],
            'GH-0020' => [['2026-08-12', 8, 0, 0, 'late', '08:20', '17:00', 20]],
            default => [],
        };
    }

    private function addHours(string $time, float $hours): string
    {
        $parts = explode(':', $time);
        $minutes = ((int) $parts[0]) * 60 + (int) $parts[1] + (int) round($hours * 60);

        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    private function addMinutes(string $time, int $minutes): string
    {
        $parts = explode(':', $time);
        $total = ((int) $parts[0]) * 60 + (int) $parts[1] + $minutes;

        return sprintf('%02d:%02d', intdiv($total, 60) % 24, $total % 60);
    }

    // ------------------------------------------------------------------
    // Payroll: period → run → records → verified calculation → release.
    // ------------------------------------------------------------------

    /** @param \Illuminate\Support\Collection<string, Employee> $staff */
    private function seedPayroll(string $code, $staff, User $actor): void
    {
        $periods = app(PayrollPeriodService::class);
        $runs = app(PayrollRunService::class);
        $records = app(PayrollRecordService::class);
        $rules = app(RuleDrivenPayrollService::class);
        $month = self::MONTHS[$code];

        $period = $periods->createPeriod([
            'period_code' => $code,
            'pay_frequency' => 'monthly',
            'start_date' => $month['start'],
            'end_date' => $month['end'],
            'payment_date' => $month['payment'],
            'notes' => self::REMARK,
        ], $actor);

        $run = $runs->createRun($period, $actor);

        foreach ($staff as $employee) {
            $records->createRecord($run->fresh(), $employee, $actor);
        }

        $options = [
            'actor' => $actor,
            'schedule' => 'schedule:monthly-paid',
            'enforce_min_wage' => true,
        ];

        if ($month['de_minimis'] !== null) {
            $options['de_minimis'] = $month['de_minimis'];
        }

        $rules->calculateRun($run->fresh(), $options);

        $runs->transition($run->fresh(), PayrollStatus::Approved, $actor, [
            'remarks' => "{$code} payroll reviewed and approved.",
        ]);
        $runs->transition($run->fresh(), PayrollStatus::Finalized, $actor, [
            'remarks' => "{$code} payroll finalized for release.",
        ]);
    }

    // ------------------------------------------------------------------
    // Claims: one paid (June + receipt), one approved (July), one intake.
    // ------------------------------------------------------------------

    /** @param \Illuminate\Support\Collection<string, Employee> $staff */
    private function seedClaims($staff, User $actor): void
    {
        if (\App\Models\Claim::query()->exists()) {
            $this->command?->info('GrandHorizonMidYear2026Seeder: claims already exist — skipping.');

            return;
        }

        $claims = app(ClaimWorkflowService::class);
        $documents = app(ClaimDocumentStorageService::class);

        // June: full lifecycle to paid (medical 2800 → approved 2500).
        $june = $claims->createClaim([
            'employee_id' => $staff['GH-0010']->getKey(),
            'claim_type' => 'medical',
            'expense_date' => '2026-06-15',
            'submitted_amount' => '2800.00',
            'description' => 'Mid-year seeder: prescription eyeglasses.',
        ], $actor);
        $documents->store($june->fresh(), $this->receiptFile('receipt-june-medical.png'), 'receipt', $actor);
        $claims->startVerification($june->fresh(), $actor);
        $claims->completeVerification($june->fresh(), ['remarks' => 'Mid-year seeder: receipts verified.'], $actor);
        $claims->approve($june->fresh(), ['approved_amount' => '2500.00', 'remarks' => 'Mid-year seeder: frame cap applied.'], $actor);
        $claims->processReimbursement($june->fresh(), [
            'amount' => '2500.00',
            'payment_method' => 'bank_transfer',
            'payment_reference' => 'BANK-2026-061',
            'remarks' => 'Mid-year seeder: June medical reimbursement.',
        ], $actor);
        $claims->markReimbursed($june->fresh(), ['remarks' => 'Mid-year seeder: paid to employee.'], $actor);

        // July: verified + approved (travel 4600 → approved 4200).
        $july = $claims->createClaim([
            'employee_id' => $staff['GH-0003']->getKey(),
            'claim_type' => 'travel',
            'expense_date' => '2026-07-16',
            'submitted_amount' => '4600.00',
            'description' => 'Mid-year seeder: supplier site visit transport.',
        ], $actor);
        $claims->startVerification($july->fresh(), $actor);
        $claims->completeVerification($july->fresh(), ['remarks' => 'Mid-year seeder: itinerary verified.'], $actor);
        $claims->approve($july->fresh(), ['approved_amount' => '4200.00', 'remarks' => 'Mid-year seeder: per-diem cap applied.'], $actor);

        // August: submitted only (meal 1850) — shows the intake state honestly.
        $claims->createClaim([
            'employee_id' => $staff['GH-0016']->getKey(),
            'claim_type' => 'meal',
            'expense_date' => '2026-08-12',
            'submitted_amount' => '1850.00',
            'description' => 'Mid-year seeder: client dinner.',
        ], $actor);
    }

    private function receiptFile(string $name): UploadedFile
    {
        // Minimal valid 1x1 PNG so MIME detection yields image/png.
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$name;
        file_put_contents($path, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    // ------------------------------------------------------------------
    // Planning: one 2026 company budget + one F&B scenario (advisory only).
    // ------------------------------------------------------------------

    private function seedPlanning(User $actor): void
    {
        if (CompensationBudget::query()->where('name', '2026 Mid-Year Workforce Budget Review')->exists()) {
            $this->command?->info('GrandHorizonMidYear2026Seeder: planning records already exist — skipping.');

            return;
        }

        $budgets = app(CompensationBudgetService::class);
        $scenarios = app(CompensationScenarioService::class);
        $compensation = app(CompensationService::class);

        $annual = 0.0;
        foreach (Employee::query()->where('employee_number', 'like', 'GH-%')->get() as $employee) {
            $structure = $compensation->activeStructure($employee);
            if ($structure !== null) {
                $annual += (float) $structure->base_salary * 12;
            }
        }

        $budgets->createBudget([
            'name' => '2026 Mid-Year Workforce Budget Review',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'scope_type' => CompensationBudget::SCOPE_COMPANY,
            'budget_amount' => round($annual * 1.08, 2),
        ], $actor);

        $scenarios->createScenario([
            'name' => '2026 Mid-Year F&B 5% Increase Review',
            'description' => 'Mid-year seeder: hypothetical 5% increase for Food and Beverage — planning only, never applied.',
            'adjustment_type' => CompensationScenario::TYPE_PERCENTAGE,
            'adjustment_value' => 5,
            'scope_type' => CompensationScenario::SCOPE_DEPARTMENT,
            'scope_value' => 'Food and Beverage',
        ], $actor);
    }

    // ------------------------------------------------------------------
    // Advisory anomaly scan of the August run (released-only baseline).
    // ------------------------------------------------------------------

    private function scanAnomalies(User $actor): void
    {
        $august = PayrollPeriod::query()->where('period_code', 'GH-2026-08M')->first();

        if ($august === null) {
            return;
        }

        $run = \App\Models\PayrollRun::query()->where('payroll_period_id', $august->getKey())->first();

        if ($run === null) {
            return;
        }

        $result = app(PayrollAnomalyService::class)->scan($run->fresh(), $actor);

        $this->command?->info('GrandHorizonMidYear2026Seeder: anomaly scan status='.($result['status'] ?? 'unknown')
            .' baseline_runs='.($result['baseline_runs'] ?? 0)
            .' anomalies='.($result['anomalies'] ?? 0).'.');
    }
}
