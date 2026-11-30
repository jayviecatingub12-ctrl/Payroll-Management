<?php

use App\Modules\Administration\Controllers\Auth\LoginController;
use App\Modules\AiAssistant\Controllers\AiAssistantController;
use App\Modules\Administration\Controllers\Auth\PasswordChangeController;
use App\Modules\Administration\Controllers\Auth\TwoFactorChallengeController;
use App\Modules\Administration\Controllers\ProfileController;
use App\Modules\Administration\Controllers\UserController;
use App\Modules\Attendance\Controllers\AttendanceController;
use App\Modules\Claims\Controllers\ArchiveController;
use App\Modules\Claims\Controllers\ClaimApprovalController;
use App\Modules\Claims\Controllers\ClaimController;
use App\Modules\Claims\Controllers\ClaimDocumentController;
use App\Modules\Claims\Controllers\ClaimHistoryController;
use App\Modules\Claims\Controllers\ClaimVerificationController;
use App\Modules\Claims\Controllers\ReimbursementController;
use App\Modules\Analytics\Controllers\BenefitsUtilizationAnalyticsController;
use App\Modules\Analytics\Controllers\ClaimsAnalyticsController;
use App\Modules\Analytics\Controllers\CompensationAnalysisAnalyticsController;
use App\Modules\Analytics\Controllers\AnalyticsDashboardController;
use App\Modules\Analytics\Controllers\AnalyticsOverviewController;
use App\Modules\Analytics\Controllers\AnalyticsPlaceholderController;
use App\Modules\Analytics\Controllers\DashboardReportsAnalyticsController;
use App\Modules\Analytics\Controllers\PayrollSummaryAnalyticsController;
use App\Modules\Analytics\Controllers\AnalyticsDecisionCenterController;
use App\Modules\Analytics\Controllers\PayrollAnomalyController;
use App\Modules\Benefits\Controllers\BenefitDependentController;
use App\Modules\Benefits\Controllers\BenefitEnrollmentController;
use App\Modules\Benefits\Controllers\BenefitPlanController;
use App\Modules\Benefits\Controllers\BenefitsHistoryController;
use App\Modules\Benefits\Controllers\BenefitsOverviewController;
use App\Modules\Benefits\Controllers\BenefitsRegistrationController;
use App\Modules\Benefits\Controllers\BenefitsReportController;
use App\Modules\Benefits\Controllers\BenefitsEligibilityController;
use App\Modules\Benefits\Controllers\HmoEnrollmentController;
use App\Modules\Benefits\Controllers\HmoPlanController;
use App\Modules\Compensation\Controllers\BonusController;
use App\Modules\Compensation\Controllers\CompensationBudgetController;
use App\Modules\Compensation\Controllers\CompensationOverviewController;
use App\Modules\Compensation\Controllers\CompensationPlanningController;
use App\Modules\Compensation\Controllers\CompensationScenarioController;
use App\Modules\Compensation\Controllers\IncentiveController;
use App\Modules\Compensation\Controllers\SalaryAdjustmentController;
use App\Modules\Compensation\Controllers\SalaryBandController;
use App\Modules\Compensation\Controllers\SalaryStructureController;
use App\Modules\Dashboard\Controllers\DashboardController;
use App\Modules\Dashboard\Controllers\ManagerDecisionCenterController;
use App\Modules\Employees\Controllers\EmployeeController;
use App\Modules\Notifications\Controllers\NotificationsController as GlobalNotificationsController;
use App\Modules\SelfService\Controllers\MyAttendanceController;
use App\Modules\SelfService\Controllers\MyBenefitController;
use App\Modules\SelfService\Controllers\MyClaimController;
use App\Modules\SelfService\Controllers\MyDashboardController;
use App\Modules\SelfService\Controllers\MyLeaveController;
use App\Modules\SelfService\Controllers\MyPayrollController;
use App\Modules\SelfService\Controllers\NotificationsController;
use App\Modules\SelfService\Controllers\ProfileController as MyProfileController;
use App\Modules\Payroll\Controllers\PayrollEmployeeInformationController;
use App\Modules\Payroll\Controllers\PayrollPeriodController;
use App\Modules\Payroll\Controllers\PayrollRecordController;
use App\Modules\Payroll\Controllers\PayrollReportController;
use App\Modules\Payroll\Controllers\PayrollRunController;
use App\Modules\Payroll\Controllers\PayslipsController;
use App\Modules\Payroll\Controllers\ThirteenthMonthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes (STEP 04 — authentication, session security & RBAC)
|--------------------------------------------------------------------------
| All state-changing routes are POST/PUT and protected by Laravel's CSRF
| middleware automatically (web group). There is no API/JSON authentication
| fallback in this step.
*/

Route::redirect('/', '/dashboard');

// Payslip Verification (STEP 24) — PUBLIC by design. Scanning the QR code on
// a payslip must let an auditor or third party confirm, without an account,
// that the payslip belongs to the employee/payroll run printed on it and that
// the run is Finalized/Paid. The token encodes only run id, employee id and a
// keyed HMAC-SHA256 signature — no personal or financial data. The static
// segment MUST be registered before the parameterised `payslips/{record}`
// route inside the auth group so guests are never asked to sign in.
Route::get('/payroll/payslips/verify', [PayslipsController::class, 'verify'])
    ->name('payroll.payslips.verify');

// Guest (unauthenticated) routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.attempt');
});

// Email two-factor challenge (Phase C). Guest-accessible by design: the
// visitor holds only server-side pending state, never an authenticated
// session. Verification and resend carry their own throttles on top of the
// service-level attempt cap and resend cooldown.
Route::middleware('guest')->group(function () {
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('two-factor.show');
    Route::post('/two-factor-verify', [TwoFactorChallengeController::class, 'verify'])
        ->middleware('throttle:two-factor')
        ->name('two-factor.verify');
    Route::post('/two-factor-resend', [TwoFactorChallengeController::class, 'resend'])
        ->middleware('throttle:two-factor-resend')
        ->name('two-factor.resend');
    Route::post('/two-factor-cancel', [TwoFactorChallengeController::class, 'cancel'])->name('two-factor.cancel');
});

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Manager Decision Center — read-only team-operations landing for
    // accounts holding Manager permissions. No permission middleware by
    // design: the controller redirects accounts with none of the
    // decision-area permissions, and every section re-checks its own
    // module permission in the view (same convention as /dashboard).
    Route::get('/manager/decision-center', ManagerDecisionCenterController::class)->name('manager.decision-center');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');

    Route::get('/profile/password', [PasswordChangeController::class, 'edit'])->name('password.change');
    Route::put('/profile/password', [PasswordChangeController::class, 'update'])->name('password.update');

    // Employee Self-Service — ownership-scoped attendance and payroll for the
    // authenticated employee only. No permission: middleware here by design:
    // access is granted by OWNERSHIP (users.employee_id, enforced server-side
    // in controllers + model policies), never by administrative permission,
    // so the Employee role needs no new grants and existing RBAC is untouched.
    Route::prefix('my')->name('my.')->group(function () {
        Route::get('/', [MyDashboardController::class, 'index'])->name('dashboard.index');
        Route::get('/profile', [MyProfileController::class, 'index'])->name('profile.index');

        // Employee leave — ownership-scoped rows plus the shared active type
        // list. No permission middleware by design (same convention as the
        // other my.* pages); bound rows pass the LeaveRequestPolicy instead.
        Route::get('/leave', [MyLeaveController::class, 'index'])->name('leave.index');
        Route::post('/leave', [MyLeaveController::class, 'store'])->name('leave.store');
        Route::post('/leave/{leave}/cancel', [MyLeaveController::class, 'cancel'])
            ->middleware('can:updateSelf,leave')->name('leave.cancel');

        Route::get('/attendance', [MyAttendanceController::class, 'index'])->name('attendance.index');
        Route::get('/attendance/history', [MyAttendanceController::class, 'history'])->name('attendance.history');
        Route::get('/attendance/calendar', [MyAttendanceController::class, 'calendar'])->name('attendance.calendar');
        Route::post('/attendance/{record}/submit', [MyAttendanceController::class, 'submit'])
            ->middleware('can:updateSelf,record')->name('attendance.submit');

        Route::get('/payroll', [MyPayrollController::class, 'index'])->name('payroll.index');
        Route::get('/payroll/{record}', [MyPayrollController::class, 'show'])
            ->middleware('can:viewSelf,record')->name('payroll.show');
        Route::get('/payroll/{record}/pdf', [MyPayrollController::class, 'pdf'])
            ->middleware('can:viewSelf,record')->name('payroll.pdf');

        // My Payslips — explicit alias over the released-payroll flow above
        // (same handler, same released-only visibility, no duplicated
        // logic): the employee portal names payslips as its own section.
        Route::get('/payslips', [MyPayrollController::class, 'index'])->name('payslips.index');

        // Employee claims — ownership-scoped rows over the existing claim
        // workflow. No permission middleware by design (same convention as
        // the other my.* pages); bound rows pass the ClaimPolicy
        // ownership-only abilities instead. Verification, approval and
        // reimbursement processing stay on the staff workflows.
        Route::get('/claims', [MyClaimController::class, 'index'])->name('claims.index');
        Route::post('/claims', [MyClaimController::class, 'store'])->name('claims.store');
        Route::get('/claims/{claim}', [MyClaimController::class, 'show'])
            ->middleware('can:viewSelf,claim')->name('claims.show');
        Route::post('/claims/{claim}/cancel', [MyClaimController::class, 'cancel'])
            ->middleware('can:cancelSelf,claim')->name('claims.cancel');
        Route::get('/claims/documents/{document}', [MyClaimController::class, 'download'])
            ->name('claims.documents.show');

        // Employee benefits — strictly read-only over the employee's own
        // enrollments and dependents plus the active plan catalogue. No
        // permission middleware by design; the detail lookup is
        // ownership-scoped inside the controller (404 for foreign rows).
        Route::get('/benefits', [MyBenefitController::class, 'index'])->name('benefits.index');
        Route::post('/benefits', [MyBenefitController::class, 'store'])->name('benefits.store');
        Route::get('/benefits/{enrollment}', [MyBenefitController::class, 'show'])->name('benefits.show');

        // Employee notifications — derived alerts plus per-user dismissals.
        // Ownership comes from the session user; alert keys are validated
        // against the user's own derived list, so nothing addressable of
        // another employee's ever exists here.
        Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/dismiss', [NotificationsController::class, 'dismiss'])->name('notifications.dismiss');
        Route::post('/notifications/dismiss-all', [NotificationsController::class, 'dismissAll'])->name('notifications.dismiss-all');
    });

    // STEP 26 — Leave Management ownership moved to Workforce Management.
    // The HR leaves.* queue (index/approve/reject) is intentionally removed:
    // submission and approval now belong to Workforce. Approved leave flows
    // back via POST /api/v1/workforce/leave/sync and is consumed in
    // Attendance & Timekeeping. Leave tables, history, and audit trails are
    // preserved. Direct visits to the old URLs now 404 (no redirect, so no
    // stale approval link can silently succeed).

    // System-wide notification center — one coherent experience for every
    // authenticated role (employees keep their Phase 4 behavior and keys).
    // Staff queue alerts are permission-gated inside the engine; dismissal
    // reuses the user-scoped dismissal table validated per user.
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [GlobalNotificationsController::class, 'index'])->name('index');
        Route::post('/dismiss', [GlobalNotificationsController::class, 'dismiss'])->name('dismiss');
        Route::post('/dismiss-all', [GlobalNotificationsController::class, 'dismissAll'])->name('dismiss-all');
    });

    // Administration — user management (server-side permission enforcement)
    Route::prefix('administration')->name('administration.')->group(function () {
        Route::get('/users', [UserController::class, 'index'])
            ->middleware('permission:users.view')->name('users.index');

        Route::get('/users/create', [UserController::class, 'create'])
            ->middleware('permission:users.create')->name('users.create');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:users.create')->name('users.store');

        Route::get('/users/{user}', [UserController::class, 'show'])
            ->middleware('permission:users.view')->name('users.show');

        Route::get('/users/{user}/edit', [UserController::class, 'edit'])
            ->middleware('permission:users.update')->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->middleware('permission:users.update')->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->middleware('permission:users.delete')->name('users.destroy');

        Route::post('/users/{user}/roles', [UserController::class, 'syncRoles'])
            ->middleware('permission:users.manage_roles')->name('users.roles');

        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])
            ->middleware('permission:users.reset_password')->name('users.reset-password');

        // Workforce integration monitor — read-only ledger view for
        // administrators (same users.view gate as user management).
        Route::get('/integration', [\App\Modules\Integration\Controllers\IntegrationMonitorController::class, 'index'])
            ->middleware('permission:users.view')->name('integration.index');

        // Audit trail — read-only system event log. Admin
        // only: audit.view is granted solely to admin by the
        // seeded matrix. No write path exists anywhere for audit rows.
        Route::get('/audit-logs', [\App\Modules\Administration\Controllers\AuditLogController::class, 'index'])
            ->middleware('permission:audit.view')->name('audit.index');
    });

    // Employee Management — module foundation (STEP 05A-2: index only),
    // STEP 05A-4: employee creation, STEP 05A-5: read-only profile, and
    // STEP 05A-6: employment lifecycle (status change, transfer/promotion/
    // position change, separation). There is deliberately NO delete/force
    // route — employee lifecycle is managed through status changes and
    // separation, and historical data is preserved in employment_history.
    Route::prefix('employees')->name('employees.')->group(function () {
        Route::get('/', [EmployeeController::class, 'index'])
            ->middleware('permission:employees.view')->name('index');

        Route::get('/create', [EmployeeController::class, 'create'])
            ->middleware('permission:employees.create')->name('create');
        Route::post('/', [EmployeeController::class, 'store'])
            ->middleware('permission:employees.create')->name('store');

        // STEP 05A-9 — employee MASTER-record editing (identity, personal and
        // remarks fields only). Lifecycle-owned fields (employment_status,
        // department, position, employment_type, hire_date, separation_date)
        // remain managed EXCLUSIVELY by the dedicated STEP 05A-6 workflows and
        // are never accepted here. There is deliberately NO delete/force
        // delete route — employees are never hard/soft-deleted.
        Route::get('/{employee}/edit', [EmployeeController::class, 'edit'])
            ->middleware('permission:employees.update')->name('edit');
        Route::put('/{employee}', [EmployeeController::class, 'update'])
            ->middleware('permission:employees.update')->name('update');

        // STEP 05A-5 — read-only employee profile view. Declared after /create
        // so the static create route matches first (no route-model conflict).
        Route::get('/{employee}', [EmployeeController::class, 'show'])
            ->middleware('permission:employees.view')->name('show');

        // STEP 05A-6 — employment status change workflow.
        Route::get('/{employee}/status/edit', [EmployeeController::class, 'statusEdit'])
            ->middleware('permission:employees.update')->name('status.edit');
        Route::put('/{employee}/status', [EmployeeController::class, 'statusUpdate'])
            ->middleware('permission:employees.update')->name('status.update');

        // STEP 05A-6 — transfer / promotion / position-or-department change.
        Route::get('/{employee}/employment/edit', [EmployeeController::class, 'employmentEdit'])
            ->middleware('permission:employees.update')->name('employment.edit');
        Route::put('/{employee}/employment', [EmployeeController::class, 'employmentUpdate'])
            ->middleware('permission:employees.update')->name('employment.update');

        // STEP 05A-6 — separation workflow (deactivate/separate permission).
        Route::get('/{employee}/separation', [EmployeeController::class, 'separationCreate'])
            ->middleware('permission:employees.deactivate')->name('separation.create');
        Route::post('/{employee}/separation', [EmployeeController::class, 'separationStore'])
            ->middleware('permission:employees.deactivate')->name('separation.store');
    });

    // Payroll (STEP 06B) — safe engine foundation & lifecycle.
    // Every route: auth middleware (outer group) + a permission middleware.
    // No DELETE route exists; payroll history is never destructively removed.
    Route::prefix('payroll')->name('payroll.')->group(function () {
        // Payroll — Employee Information: a payroll-scoped, read-only view
        // over the SHARED employee master data. It deliberately does NOT
        // reuse employees.index as its route identity — the PAYROLL sidebar
        // child must stay navigationally distinct from WORKFORCE → Employees
        // so the two modules can never share one active navigation state.
        // Protected by payroll.view, matching the sidebar child gate; the
        // Workforce employee directory keeps its own employees.view gate.
        Route::get('/employee-information', [PayrollEmployeeInformationController::class, 'index'])
            ->middleware('permission:payroll.view')->name('employee-information.index');

        // Payroll periods
        Route::get('/periods', [PayrollPeriodController::class, 'index'])
            ->middleware('permission:payroll.view')->name('periods.index');
        Route::get('/periods/create', [PayrollPeriodController::class, 'create'])
            ->middleware('permission:payroll.compute')->name('periods.create');
        Route::post('/periods', [PayrollPeriodController::class, 'store'])
            ->middleware('permission:payroll.compute')->name('periods.store');
        Route::get('/periods/{period}/edit', [PayrollPeriodController::class, 'edit'])
            ->middleware('permission:payroll.compute')->name('periods.edit');
        Route::put('/periods/{period}', [PayrollPeriodController::class, 'update'])
            ->middleware('permission:payroll.compute')->name('periods.update');
        Route::get('/periods/{period}', [PayrollPeriodController::class, 'show'])
            ->middleware('permission:payroll.view')->name('periods.show');

        // Payroll runs (container + controlled lifecycle)
        Route::get('/runs', [PayrollRunController::class, 'index'])
            ->middleware('permission:payroll.view')->name('runs.index');
        Route::post('/periods/{period}/runs', [PayrollRunController::class, 'store'])
            ->middleware('permission:payroll.compute')->name('runs.store');
        Route::get('/runs/{run}', [PayrollRunController::class, 'show'])
            ->middleware('permission:payroll.view')->name('runs.show');
        Route::post('/runs/{run}/calculate', [PayrollRunController::class, 'calculate'])
            ->middleware('permission:payroll.compute')->name('runs.calculate');
        // Explicit verified-rule calculation (STEP 35 — 07-rule-driven).
        // Same payroll.compute authorization as the standard Calculate
        // above; Draft-only; delegates to RuleDrivenPayrollService.
        Route::post('/runs/{run}/calculate-rules', [PayrollRunController::class, 'calculateWithRules'])
            ->middleware('permission:payroll.compute')->name('runs.calculate-rules');
        Route::post('/runs/{run}/approve', [PayrollRunController::class, 'approve'])
            ->middleware('permission:payroll.approve')->name('runs.approve');
        Route::post('/runs/{run}/finalize', [PayrollRunController::class, 'finalize'])
            ->middleware('permission:payroll.finalize')->name('runs.finalize');
        Route::post('/runs/{run}/pay', [PayrollRunController::class, 'pay'])
            ->middleware('permission:payroll.finalize')->name('runs.pay');
        Route::post('/runs/{run}/void', [PayrollRunController::class, 'void'])
            ->middleware('permission:payroll.void')->name('runs.void');
        // Still-empty draft deletion (safe-only; the service refuses anything
        // with records or history) plus completed-run archiving/restoration
        // (visibility state only — workflow and records untouched).
        Route::delete('/runs/{run}', [PayrollRunController::class, 'destroy'])
            ->middleware('permission:payroll.void')->name('runs.destroy');
        Route::post('/runs/{run}/archive', [PayrollRunController::class, 'archive'])
            ->middleware('permission:payroll.archive')->name('runs.archive');
        Route::post('/runs/{run}/restore', [PayrollRunController::class, 'restore'])
            ->middleware('permission:payroll.archive')->name('runs.restore');

        // Payroll records (snapshotted per-employee rows + detail entries)
        Route::post('/runs/{run}/records', [PayrollRecordController::class, 'store'])
            ->middleware('permission:payroll.compute')->name('records.store');
        Route::get('/records/{record}', [PayrollRecordController::class, 'show'])
            ->middleware('permission:payroll.view')->name('records.show');
        Route::post('/records/{record}/earnings', [PayrollRecordController::class, 'addEarning'])
            ->middleware('permission:payroll.compute')->name('records.earnings.store');
        Route::post('/records/{record}/deductions', [PayrollRecordController::class, 'addDeduction'])
            ->middleware('permission:payroll.compute')->name('records.deductions.store');
        // Explicit 13th-month posting into one mutable record (review/compute
        // lives on the record detail page below; posting reuses
        // payroll.compute like the other record mutations and refuses
        // locked/voided history). There is deliberately no 13th-month index
        // route and no sidebar item: 13th Month Pay is a payroll-record
        // feature, never a module and never a bonus type.
        Route::post('/records/{record}/thirteenth', [ThirteenthMonthController::class, 'post'])
            ->middleware('permission:payroll.compute')->name('records.thirteenth.store');

        // Payslip Generation (STEP 10) — read-only payslip presentation over
        // stored payroll records of RELEASED runs (finalized + paid). The
        // controller re-checks eligibility (404 for unreleased records) and
        // authorizes against the parent run, so a middleware gap can never
        // expose an official payslip for unreleased payroll. No write routes.
        Route::get('/payslips', [PayslipsController::class, 'index'])
            ->middleware('permission:payroll.view')->name('payslips.index');
        Route::get('/payslips/{record}', [PayslipsController::class, 'show'])
            ->middleware('permission:payroll.view')->name('payslips.show');
        Route::get('/payslips/{record}/pdf', [PayslipsController::class, 'pdf'])
            ->middleware('permission:payroll.view')->name('payslips.pdf');

        // Payroll Reports (STEP 10) — read-only aggregations + streamed CSV
        // exports of the exact same filtered result sets the pages display.
        // Default scope: released runs (finalized + paid); an explicit status
        // filter may inspect any stored run state. No write routes.
        Route::get('/reports', [PayrollReportController::class, 'index'])
            ->middleware('permission:payroll.view')->name('reports.index');
        // Legacy per-page advisory endpoint (panel removed; /ai-assistant is primary).
        // POST-only, throttled, no free-text input.
        Route::post('/reports/ai-analysis', [PayrollReportController::class, 'generateAiAnalysis'])
            ->middleware(['permission:payroll.view', 'throttle:10,1'])->name('reports.ai-analysis');
        Route::get('/reports/summary', [PayrollReportController::class, 'summary'])
            ->middleware('permission:payroll.view')->name('reports.summary');
        Route::get('/reports/employees', [PayrollReportController::class, 'employees'])
            ->middleware('permission:payroll.view')->name('reports.employees');
        Route::get('/reports/earnings', [PayrollReportController::class, 'earnings'])
            ->middleware('permission:payroll.view')->name('reports.earnings');
        Route::get('/reports/deductions', [PayrollReportController::class, 'deductions'])
            ->middleware('permission:payroll.view')->name('reports.deductions');
        Route::get('/reports/history', [PayrollReportController::class, 'history'])
            ->middleware('permission:payroll.view')->name('reports.history');

        Route::get('/reports/summary/export', [PayrollReportController::class, 'exportSummary'])
            ->middleware('permission:payroll.view')->name('reports.summary.export');
        Route::get('/reports/employees/export', [PayrollReportController::class, 'exportEmployees'])
            ->middleware('permission:payroll.view')->name('reports.employees.export');
        Route::get('/reports/earnings/export', [PayrollReportController::class, 'exportEarnings'])
            ->middleware('permission:payroll.view')->name('reports.earnings.export');
        Route::get('/reports/deductions/export', [PayrollReportController::class, 'exportDeductions'])
            ->middleware('permission:payroll.view')->name('reports.deductions.export');
        Route::get('/reports/history/export', [PayrollReportController::class, 'exportHistory'])
            ->middleware('permission:payroll.view')->name('reports.history.export');

        // Payroll Reports dashboard (STEP 10) — period-aware exports + print.
        // Every export preserves the selected Weekly/Monthly/Annual period and
        // the active filters through the query string, so a shared link, PDF,
        // Excel or CSV all reproduce the same reporting scope.
        Route::get('/reports/export/pdf', [PayrollReportController::class, 'exportPdf'])
            ->middleware('permission:payroll.view')->name('reports.export.pdf');
        Route::get('/reports/export/excel', [PayrollReportController::class, 'exportExcel'])
            ->middleware('permission:payroll.view')->name('reports.export.excel');
        Route::get('/reports/export/csv', [PayrollReportController::class, 'exportCsv'])
            ->middleware('permission:payroll.view')->name('reports.export.csv');
        Route::get('/reports/print', [PayrollReportController::class, 'printReport'])
            ->middleware('permission:payroll.view')->name('reports.print');

        // Attendance & Timekeeping (STEP 09) — payroll-scoped factual
        // attendance and its approval workflow. Every route: auth middleware
        // (outer group) + a permission middleware; the controller re-checks
        // via Gate::authorize so a middleware gap can never expose data.
        // No DELETE route exists — attendance history is never destructively
        // removed; punch corrections arrive through a new Workforce sync.
        Route::get('/attendance', [AttendanceController::class, 'index'])
            ->middleware('permission:attendance.view')->name('attendance.index');
        Route::get('/attendance/{record}', [AttendanceController::class, 'show'])
            ->middleware('permission:attendance.view')->name('attendance.show');
        Route::post('/attendance/{record}/submit', [AttendanceController::class, 'submit'])
            ->middleware('permission:attendance.update')->name('attendance.submit');
        Route::post('/attendance/{record}/approve', [AttendanceController::class, 'approve'])
            ->middleware('permission:attendance.approve')->name('attendance.approve');
        Route::post('/attendance/{record}/reject', [AttendanceController::class, 'reject'])
            ->middleware('permission:attendance.approve')->name('attendance.reject');
    });

    // Compensation (STEP 07A) — authoritative salary structures & adjustments.
    // Every route: auth middleware (outer group) + a permission middleware.
    // There is deliberately NO delete/force route: compensation history is
    // preserved through the supersede workflow and append-only adjustments.
    Route::prefix('compensation')->name('compensation.')->group(function () {
        // Salary structures (date-effective, history-preserving)
        Route::get('/structures', [SalaryStructureController::class, 'index'])
            ->middleware('permission:compensation.view')->name('structures.index');
        Route::get('/structures/create', [SalaryStructureController::class, 'create'])
            ->middleware('permission:compensation.manage')->name('structures.create');
        Route::post('/structures', [SalaryStructureController::class, 'store'])
            ->middleware('permission:compensation.manage')->name('structures.store');
        Route::get('/structures/{structure}', [SalaryStructureController::class, 'show'])
            ->middleware('permission:compensation.view')->name('structures.show');
        Route::get('/structures/{structure}/edit', [SalaryStructureController::class, 'edit'])
            ->middleware('permission:compensation.manage')->name('structures.edit');
        Route::put('/structures/{structure}', [SalaryStructureController::class, 'update'])
            ->middleware('permission:compensation.manage')->name('structures.update');

        // Salary adjustments (append-only dated events)
        Route::get('/adjustments', [SalaryAdjustmentController::class, 'index'])
            ->middleware('permission:compensation.view')->name('adjustments.index');
        Route::get('/adjustments/create', [SalaryAdjustmentController::class, 'create'])
            ->middleware('permission:compensation.manage')->name('adjustments.create');
        Route::post('/adjustments', [SalaryAdjustmentController::class, 'store'])
            ->middleware('permission:compensation.manage')->name('adjustments.store');

        // Bonuses (append-only dated events — create/index, deliberately NO edit/delete)
        Route::get('/bonuses', [BonusController::class, 'index'])
            ->middleware('permission:compensation.view')->name('bonuses.index');
        Route::get('/bonuses/create', [BonusController::class, 'create'])
            ->middleware('permission:compensation.manage')->name('bonuses.create');
        Route::post('/bonuses', [BonusController::class, 'store'])
            ->middleware('permission:compensation.manage')->name('bonuses.store');

        // Incentives (append-only dated events — create/index, deliberately NO edit/delete)
        Route::get('/incentives', [IncentiveController::class, 'index'])
            ->middleware('permission:compensation.view')->name('incentives.index');
        Route::get('/incentives/create', [IncentiveController::class, 'create'])
            ->middleware('permission:compensation.manage')->name('incentives.create');
        Route::post('/incentives', [IncentiveController::class, 'store'])
            ->middleware('permission:compensation.manage')->name('incentives.store');

        // Employee Compensation Overview (read-only, built from authoritative records)
        Route::get('/overview', [CompensationOverviewController::class, 'index'])
            ->middleware('permission:compensation.view')->name('overview.index');
        Route::get('/overview/{employee}', [CompensationOverviewController::class, 'show'])
            ->middleware('permission:compensation.view')->name('overview.show');

        // Integrated Compensation Planning (Phase 2 thesis feature) — a
        // FEATURE of this module, not a new module: salary bands,
        // positioning, budgets and hypothetical scenarios. Advisory only;
        // nothing here assigns or changes compensation.
        Route::get('/planning', [CompensationPlanningController::class, 'index'])
            ->middleware('permission:compensation.view')->name('planning.index');
        Route::get('/positioning', [CompensationPlanningController::class, 'positioning'])
            ->middleware('permission:compensation.view')->name('positioning.index');
        Route::get('/positioning/export/csv', [CompensationPlanningController::class, 'exportPositioningCsv'])
            ->middleware('permission:compensation.view')->name('positioning.export.csv');
        Route::get('/positioning/export/excel', [CompensationPlanningController::class, 'exportPositioningExcel'])
            ->middleware('permission:compensation.view')->name('positioning.export.excel');
        Route::get('/positioning/export/pdf', [CompensationPlanningController::class, 'exportPositioningPdf'])
            ->middleware('permission:compensation.view')->name('positioning.export.pdf');
        Route::get('/positioning/print', [CompensationPlanningController::class, 'printPositioning'])
            ->middleware('permission:compensation.view')->name('positioning.print');

        // Salary bands (planning references — deactivate, never delete)
        Route::get('/bands', [SalaryBandController::class, 'index'])
            ->middleware('permission:compensation.view')->name('bands.index');
        Route::get('/bands/create', [SalaryBandController::class, 'create'])
            ->middleware('permission:compensation.manage')->name('bands.create');
        Route::post('/bands', [SalaryBandController::class, 'store'])
            ->middleware('permission:compensation.manage')->name('bands.store');
        Route::get('/bands/{band}/edit', [SalaryBandController::class, 'edit'])
            ->middleware('permission:compensation.manage')->name('bands.edit');
        Route::put('/bands/{band}', [SalaryBandController::class, 'update'])
            ->middleware('permission:compensation.manage')->name('bands.update');
        Route::post('/bands/{band}/deactivate', [SalaryBandController::class, 'deactivate'])
            ->middleware('permission:compensation.manage')->name('bands.deactivate');
        Route::post('/bands/{band}/reactivate', [SalaryBandController::class, 'reactivate'])
            ->middleware('permission:compensation.manage')->name('bands.reactivate');

        // Compensation budgets (advisory envelopes)
        Route::get('/budgets', [CompensationBudgetController::class, 'index'])
            ->middleware('permission:compensation.view')->name('budgets.index');
        Route::get('/budgets/create', [CompensationBudgetController::class, 'create'])
            ->middleware('permission:compensation.manage')->name('budgets.create');
        Route::post('/budgets', [CompensationBudgetController::class, 'store'])
            ->middleware('permission:compensation.manage')->name('budgets.store');
        Route::get('/budgets/{budget}', [CompensationBudgetController::class, 'show'])
            ->middleware('permission:compensation.view')->name('budgets.show');
        Route::get('/budgets/{budget}/edit', [CompensationBudgetController::class, 'edit'])
            ->middleware('permission:compensation.manage')->name('budgets.edit');
        Route::put('/budgets/{budget}', [CompensationBudgetController::class, 'update'])
            ->middleware('permission:compensation.manage')->name('budgets.update');
        Route::post('/budgets/{budget}/archive', [CompensationBudgetController::class, 'archive'])
            ->middleware('permission:compensation.manage')->name('budgets.archive');
        Route::post('/budgets/{budget}/reactivate', [CompensationBudgetController::class, 'reactivate'])
            ->middleware('permission:compensation.manage')->name('budgets.reactivate');

        // Hypothetical scenarios (planning snapshots — no apply action exists)
        Route::get('/scenarios', [CompensationScenarioController::class, 'index'])
            ->middleware('permission:compensation.view')->name('scenarios.index');
        Route::get('/scenarios/create', [CompensationScenarioController::class, 'create'])
            ->middleware('permission:compensation.manage')->name('scenarios.create');
        Route::post('/scenarios', [CompensationScenarioController::class, 'store'])
            ->middleware('permission:compensation.manage')->name('scenarios.store');
        Route::get('/scenarios/{scenario}', [CompensationScenarioController::class, 'show'])
            ->middleware('permission:compensation.view')->name('scenarios.show');
        Route::post('/scenarios/{scenario}/transition', [CompensationScenarioController::class, 'transition'])
            ->middleware('permission:compensation.manage')->name('scenarios.transition');
        Route::get('/scenarios/{scenario}/export/csv', [CompensationScenarioController::class, 'exportCsv'])
            ->middleware('permission:compensation.view')->name('scenarios.export.csv');
        Route::get('/scenarios/{scenario}/export/excel', [CompensationScenarioController::class, 'exportExcel'])
            ->middleware('permission:compensation.view')->name('scenarios.export.excel');
        Route::get('/scenarios/{scenario}/export/pdf', [CompensationScenarioController::class, 'exportPdf'])
            ->middleware('permission:compensation.view')->name('scenarios.export.pdf');
        Route::get('/scenarios/{scenario}/print', [CompensationScenarioController::class, 'print'])
            ->middleware('permission:compensation.view')->name('scenarios.print');
    });

    // Claims & Reimbursement (STEP 16) — claim requests, document verification,
    // approval, reimbursement processing and claims history. Every route: auth
    // middleware (outer group) + a permission middleware; controllers re-check
    // via Gate::authorize so a middleware gap can never expose data.
    // There is deliberately NO delete route: cancelled, rejected, processed and
    // reimbursed claims remain historically visible. Claims & Payroll stay
    // separate modules — nothing here writes payroll records.
    //
    // Static queue/history children are declared BEFORE /{claim} so route-model
    // binding can never swallow /claims/verification-style URLs.
    Route::prefix('claims')->name('claims.')->group(function () {
        // Claim Requests — directory + submission + detail
        Route::get('/', [ClaimController::class, 'index'])
            ->middleware('permission:claims.view')->name('index');
        Route::get('/create', [ClaimController::class, 'create'])
            ->middleware('permission:claims.create')->name('create');
        Route::post('/', [ClaimController::class, 'store'])
            ->middleware('permission:claims.create')->name('store');

        // Claims History — the complete, filterable, pageable claim ledger
        Route::get('/history', [ClaimHistoryController::class, 'index'])
            ->middleware('permission:claims.view')->name('history.index');

        // Claims History detail — read-only module-scoped detail over the
        // same claim record. Static segment keeps it ahead of /{claim}.
        Route::get('/history/{claim}', [ClaimHistoryController::class, 'show'])
            ->middleware('permission:claims.view')->name('history.show');
        // Legacy per-page advisory endpoint (panel removed; /ai-assistant is primary)
        // aggregates. POST-only, throttled, no free-text input.
        Route::post('/history/ai-analysis', [ClaimHistoryController::class, 'generateAiAnalysis'])
            ->middleware(['permission:claims.view', 'throttle:10,1'])->name('history.ai-analysis');

        // Document Verification queue
        Route::get('/verification', [ClaimVerificationController::class, 'index'])
            ->middleware('permission:claims.review')->name('verification.index');

        // Document Verification detail — module-scoped detail over the same
        // claim record (no duplicate workflow; forms POST to the existing
        // verification routes). Static segment keeps it ahead of /{claim}.
        Route::get('/verification/{claim}', [ClaimVerificationController::class, 'show'])
            ->middleware('permission:claims.review')->name('verification.show');

        // Claim Approval queue
        Route::get('/approval', [ClaimApprovalController::class, 'index'])
            ->middleware('permission:claims.approve')->name('approval.index');

        // Claim Approval detail — module-scoped detail over the same claim
        // record (approve/reject POST to the existing approval routes).
        Route::get('/approval/{claim}', [ClaimApprovalController::class, 'show'])
            ->middleware('permission:claims.approve')->name('approval.show');

        // Reimbursement Processing queue
        Route::get('/reimbursement', [ReimbursementController::class, 'index'])
            ->middleware('permission:claims.process')->name('reimbursement.index');

        // Reimbursement detail — module-scoped detail over the same claim
        // record (forms POST to the existing reimbursement routes).
        Route::get('/reimbursement/{claim}', [ReimbursementController::class, 'show'])
            ->middleware('permission:claims.process')->name('reimbursement.show');

        // Claim detail
        Route::get('/{claim}', [ClaimController::class, 'show'])
            ->middleware('permission:claims.view')->name('show');

        // Supporting documents (private storage, authorized download only)
        Route::post('/{claim}/documents', [ClaimDocumentController::class, 'store'])
            ->middleware('permission:claims.create')->name('documents.store');
        Route::get('/documents/{document}', [ClaimDocumentController::class, 'show'])
            ->middleware('permission:claims.view')->name('documents.show');

        // Cancellation (owner/creator initiated; history-preserving)
        Route::post('/{claim}/cancellation', [ClaimController::class, 'cancel'])
            ->middleware('permission:claims.create')->name('cancellation');

        // History archiving (history-management state only — the claim keeps
        // its workflow status and every history row; see ArchiveController).
        Route::post('/{claim}/archive', [ArchiveController::class, 'archive'])
            ->middleware('permission:claims.archive')->name('archive');
        Route::post('/{claim}/restore', [ArchiveController::class, 'restore'])
            ->middleware('permission:claims.archive')->name('restore');

        // Verification transitions (submitted → under_review → verified/rejected)
        Route::post('/{claim}/verification/start', [ClaimVerificationController::class, 'start'])
            ->middleware('permission:claims.review')->name('verification.start');
        Route::post('/{claim}/verification/complete', [ClaimVerificationController::class, 'complete'])
            ->middleware('permission:claims.review')->name('verification.complete');
        Route::post('/{claim}/verification/fail', [ClaimVerificationController::class, 'fail'])
            ->middleware('permission:claims.review')->name('verification.fail');

        // Approval transitions (verified → approved/rejected)
        Route::post('/{claim}/approval', [ClaimApprovalController::class, 'approve'])
            ->middleware('permission:claims.approve')->name('approval.approve');
        Route::post('/{claim}/rejection', [ClaimApprovalController::class, 'reject'])
            ->middleware('permission:claims.approve')->name('approval.reject');

        // Reimbursement transitions (approved → processed → paid; failures are
        // recorded append-only and stay retryable while the claim is approved).
        Route::post('/{claim}/reimbursement', [ReimbursementController::class, 'process'])
            ->middleware('permission:claims.process')->name('reimbursement.process');
        Route::post('/{claim}/reimbursement/fail', [ReimbursementController::class, 'fail'])
            ->middleware('permission:claims.process')->name('reimbursement.fail');
        Route::post('/{claim}/reimbursement/paid', [ReimbursementController::class, 'markPaid'])
            ->middleware('permission:claims.process')->name('reimbursement.paid');
    });

    // HMO & Benefits Administration (STEP 22) — benefit plans, HMO plans,
    // employee enrollments, dependents and history. Every route: auth
    // middleware (outer group) + a permission middleware; controllers
    // re-check via Gate::authorize so a middleware gap can never expose data.
    // There are deliberately NO delete routes for plans or enrollments —
    // history is preserved; only dependents can be "removed" (status flag,
    // never a destructive delete).
    //
    // User-facing architecture: EXACTLY five sidebar submodules (HMO
    // Enrollment, Benefits Registration, Benefits Eligibility, Benefits
    // Monitoring, Benefits Reports). The four *_enrollment/registration/
    // eligibility/monitoring landing routes are pure navigation entry
    // points over the SAME underlying data and workflow routes — no
    // existing route was renamed, moved or removed.
    Route::prefix('benefits')->name('benefits.')->group(function () {
        // Submodule landing: HMO Enrollment — HMO-scoped enrollments and
        // plan directory entry points (reuses the same underlying data as
        // benefits.hmo.* and benefits.enrollments.*).
        Route::get('/hmo-enrollment', [HmoEnrollmentController::class, 'index'])
            ->middleware('permission:benefits.view')->name('hmo-enrollment.index');

        // Submodule landing: Benefits Registration — non-HMO benefit
        // registrations plus entry points into the plan directory and
        // dependents registry.
        Route::get('/registration', [BenefitsRegistrationController::class, 'index'])
            ->middleware('permission:benefits.view')->name('registration.index');

        // Submodule landing: Benefits Eligibility — rule transparency and
        // per-employee evaluation (reuses BenefitPlanService evaluation
        // logic; no eligibility rules are invented here).
        Route::get('/eligibility', [BenefitsEligibilityController::class, 'index'])
            ->middleware('permission:benefits.view')->name('eligibility.index');

        // Submodule landing: Benefits Monitoring — consolidated overview.
        // The monitoring landing resolves to the existing (enhanced)
        // overview dashboard so existing deep links keep working.
        Route::get('/monitoring', fn () => redirect()->route('benefits.overview.index'))
            ->middleware('permission:benefits.view')->name('monitoring.index');

        // Overview dashboard (Benefits Monitoring)
        Route::get('/overview', [BenefitsOverviewController::class, 'index'])
            ->middleware('permission:benefits.view')->name('overview.index');

        // Benefit plans (directory, CRUD without delete, eligibility rules)
        Route::get('/plans', [BenefitPlanController::class, 'index'])
            ->middleware('permission:benefits.view')->name('plans.index');
        Route::get('/plans/create', [BenefitPlanController::class, 'create'])
            ->middleware('permission:benefits.manage')->name('plans.create');
        Route::post('/plans', [BenefitPlanController::class, 'store'])
            ->middleware('permission:benefits.manage')->name('plans.store');
        Route::get('/plans/{plan}', [BenefitPlanController::class, 'show'])
            ->middleware('permission:benefits.view')->name('plans.show');
        Route::get('/plans/{plan}/edit', [BenefitPlanController::class, 'edit'])
            ->middleware('permission:benefits.manage')->name('plans.edit');
        Route::put('/plans/{plan}', [BenefitPlanController::class, 'update'])
            ->middleware('permission:benefits.manage')->name('plans.update');
        Route::post('/plans/{plan}/deactivate', [BenefitPlanController::class, 'deactivate'])
            ->middleware('permission:benefits.manage')->name('plans.deactivate');
        Route::post('/plans/{plan}/reactivate', [BenefitPlanController::class, 'reactivate'])
            ->middleware('permission:benefits.manage')->name('plans.reactivate');
        Route::post('/plans/{plan}/eligibility-rules', [BenefitPlanController::class, 'storeEligibilityRule'])
            ->middleware('permission:benefits.manage')->name('plans.eligibility-rules.store');
        Route::delete('/plans/{plan}/eligibility-rules/{rule}', [BenefitPlanController::class, 'destroyEligibilityRule'])
            ->middleware('permission:benefits.manage')->name('plans.eligibility-rules.destroy');

        // HMO plans — HMO-scoped view over the same authoritative plans
        Route::get('/hmo', [HmoPlanController::class, 'index'])
            ->middleware('permission:benefits.view')->name('hmo.index');
        Route::get('/hmo/create', [HmoPlanController::class, 'create'])
            ->middleware('permission:benefits.manage')->name('hmo.create');
        Route::post('/hmo', [HmoPlanController::class, 'store'])
            ->middleware('permission:benefits.manage')->name('hmo.store');
        Route::get('/hmo/{plan}', [HmoPlanController::class, 'show'])
            ->middleware('permission:benefits.view')->name('hmo.show');
        Route::get('/hmo/{plan}/edit', [HmoPlanController::class, 'edit'])
            ->middleware('permission:benefits.manage')->name('hmo.edit');
        Route::put('/hmo/{plan}', [HmoPlanController::class, 'update'])
            ->middleware('permission:benefits.manage')->name('hmo.update');
        Route::post('/hmo/{plan}/deactivate', [HmoPlanController::class, 'deactivate'])
            ->middleware('permission:benefits.manage')->name('hmo.deactivate');
        Route::post('/hmo/{plan}/reactivate', [HmoPlanController::class, 'reactivate'])
            ->middleware('permission:benefits.manage')->name('hmo.reactivate');

        // Employee enrollments (lifecycle: enroll → activate → suspend/resume
        // → terminate; contributions append-only; dependents sync)
        Route::get('/enrollments', [BenefitEnrollmentController::class, 'index'])
            ->middleware('permission:benefits.view')->name('enrollments.index');
        Route::get('/enrollments/create', [BenefitEnrollmentController::class, 'create'])
            ->middleware('permission:benefits.manage')->name('enrollments.create');
        Route::post('/enrollments', [BenefitEnrollmentController::class, 'store'])
            ->middleware('permission:benefits.manage')->name('enrollments.store');
        Route::get('/enrollments/{enrollment}', [BenefitEnrollmentController::class, 'show'])
            ->middleware('permission:benefits.view')->name('enrollments.show');
        Route::post('/enrollments/{enrollment}/activate', [BenefitEnrollmentController::class, 'activate'])
            ->middleware('permission:benefits.manage')->name('enrollments.activate');
        Route::post('/enrollments/{enrollment}/suspend', [BenefitEnrollmentController::class, 'suspend'])
            ->middleware('permission:benefits.manage')->name('enrollments.suspend');
        Route::post('/enrollments/{enrollment}/resume', [BenefitEnrollmentController::class, 'resume'])
            ->middleware('permission:benefits.manage')->name('enrollments.resume');
        Route::post('/enrollments/{enrollment}/terminate', [BenefitEnrollmentController::class, 'terminate'])
            ->middleware('permission:benefits.manage')->name('enrollments.terminate');
        Route::post('/enrollments/{enrollment}/contributions', [BenefitEnrollmentController::class, 'updateContributions'])
            ->middleware('permission:benefits.manage')->name('enrollments.contributions.update');
        Route::get('/enrollments/{enrollment}/dependents/edit', [BenefitEnrollmentController::class, 'editDependents'])
            ->middleware('permission:benefits.manage')->name('enrollments.dependents.edit');
        Route::put('/enrollments/{enrollment}/dependents', [BenefitEnrollmentController::class, 'syncDependents'])
            ->middleware('permission:benefits.manage')->name('enrollments.dependents.sync');

        // Dependents registry (privacy-minimal; remove = status flag,
        // never a destructive delete)
        Route::get('/dependents', [BenefitDependentController::class, 'index'])
            ->middleware('permission:benefits.manage')->name('dependents.index');
        Route::get('/dependents/create', [BenefitDependentController::class, 'create'])
            ->middleware('permission:benefits.manage')->name('dependents.create');
        Route::post('/dependents', [BenefitDependentController::class, 'store'])
            ->middleware('permission:benefits.manage')->name('dependents.store');
        Route::delete('/dependents/{dependent}', [BenefitDependentController::class, 'destroy'])
            ->middleware('permission:benefits.manage')->name('dependents.destroy');

        // History (read-only ledger of all enrollment records)
        Route::get('/history', [BenefitsHistoryController::class, 'index'])
            ->middleware('permission:benefits.view')->name('history.index');

        // Reports (on-screen + CSV/XLSX export)
        Route::get('/reports', [BenefitsReportController::class, 'index'])
            ->middleware('permission:benefits.view')->name('reports.index');
        Route::get('/reports/export', [BenefitsReportController::class, 'export'])
            ->middleware('permission:benefits.view')->name('reports.export');
        // Legacy per-page advisory endpoint (panel removed; /ai-assistant is primary).
        // POST-only, throttled, no free-text input.
        Route::post('/reports/ai-analysis', [BenefitsReportController::class, 'generateAiAnalysis'])
            ->middleware(['permission:benefits.view', 'throttle:10,1'])->name('reports.ai-analysis');
    });

    // HR ANALYTICS DASHBOARD — read-only management insights aggregated from
    // the EXISTING authoritative module data (payroll, compensation, claims,
    // benefits). No analytics writes, no duplicate tables, no ML. Route-level
    // enforcement uses the existing analytics.view permission convention;
    // controllers additionally Gate::authorize() (shared gate source of truth).
    Route::prefix('analytics')->name('analytics.')->group(function () {
        // Module landing page (HR ANALYTICS DASHBOARD overview).
        Route::get('/', AnalyticsDashboardController::class)
            ->middleware('permission:analytics.view')->name('index');

        // Legacy per-page advisory endpoint (panel removed; /ai-assistant is
        // primary). POST-only, throttled, no free-text input; the
        // controller builds a fixed aggregate context.
        Route::post('/ai-analysis', [AnalyticsDashboardController::class, 'generateAiAnalysis'])
            ->middleware(['permission:analytics.view', 'throttle:10,1'])->name('ai-analysis.generate');

        // Analytics Overview — navigation hub grouping the four descriptive
        // areas (Payroll Summary, Compensation Analysis, Claims Analytics,
        // Benefits Utilization). Navigation only; every card links to the
        // existing authoritative route. Same analytics.view contract.
        Route::get('/overview', AnalyticsOverviewController::class)
            ->middleware('permission:analytics.view')->name('overview.index');

        // Payroll Summary — fully implemented read-only analytics page plus its
        // CSV export (real filtered data, selected period preserved, audited
        // like the Payroll Reports exports).
        Route::get('/payroll-summary', [PayrollSummaryAnalyticsController::class, 'index'])
            ->middleware('permission:analytics.view')->name('payroll-summary.index');
        Route::get('/payroll-summary/export', [PayrollSummaryAnalyticsController::class, 'export'])
            ->middleware('permission:analytics.view')->name('payroll-summary.export');

        // Placeholder submodules — honest "analytics pending" pages only.
        // Real analytics for these areas arrive in dedicated later steps.
        // Compensation Analysis — fully implemented read-only analytics page
        // plus its CSV export (real filtered data, selected period preserved,
        // audited like the Payroll Summary exports).
        Route::get('/compensation-analysis', [CompensationAnalysisAnalyticsController::class, 'index'])
            ->middleware('permission:analytics.view')->name('compensation-analysis.index');
        Route::get('/compensation-analysis/export', [CompensationAnalysisAnalyticsController::class, 'export'])
            ->middleware('permission:analytics.view')->name('compensation-analysis.export');
        Route::get('/claims-analytics', [ClaimsAnalyticsController::class, 'index'])
            ->middleware('permission:analytics.view')->name('claims-analytics.index');
        Route::get('/claims-analytics/export', [ClaimsAnalyticsController::class, 'export'])
            ->middleware('permission:analytics.view')->name('claims-analytics.export');
        // Benefits Utilization — fully implemented read-only analytics page
        // plus its CSV export (real filtered data, selected period preserved,
        // audited like the other analytics exports).
        Route::get('/benefits-utilization', [BenefitsUtilizationAnalyticsController::class, 'index'])
            ->middleware('permission:analytics.view')->name('benefits-utilization.index');
        Route::get('/benefits-utilization/export', [BenefitsUtilizationAnalyticsController::class, 'export'])
            ->middleware('permission:analytics.view')->name('benefits-utilization.export');

        // Dashboard Reports — centralized READ-ONLY reporting layer consolidating
        // the four authoritative analytics services (payroll, compensation, claims,
        // benefits) for the SAME shared ReportingPeriod. No recalculation, no
        // duplicate aggregation — every figure is delegated to its authoritative
        // service. Supports period selection (weekly/monthly/annual) and section
        // selection (all/payroll/compensation/claims/benefits). Exports audited.
        Route::get('/reports', [DashboardReportsAnalyticsController::class, 'index'])
            ->middleware('permission:analytics.view')->name('reports.index');
        Route::get('/reports/print', [DashboardReportsAnalyticsController::class, 'print'])
            ->middleware('permission:analytics.view')->name('reports.print');
        Route::get('/reports/export/csv', [DashboardReportsAnalyticsController::class, 'exportCsv'])
            ->middleware('permission:analytics.view')->name('reports.export.csv');
        Route::get('/reports/export/excel', [DashboardReportsAnalyticsController::class, 'exportExcel'])
            ->middleware('permission:analytics.view')->name('reports.export.excel');
        Route::get('/reports/export/pdf', [DashboardReportsAnalyticsController::class, 'exportPdf'])
            ->middleware('permission:analytics.view')->name('reports.export.pdf');

        // Aliases with dashboard-reports prefix (spec suggested naming) — same
        // controller, same permission, narrow active state handled in sidebar.
        Route::get('/dashboard-reports', [DashboardReportsAnalyticsController::class, 'index'])
            ->middleware('permission:analytics.view')->name('dashboard-reports.index');
        Route::get('/dashboard-reports/print', [DashboardReportsAnalyticsController::class, 'print'])
            ->middleware('permission:analytics.view')->name('dashboard-reports.print');
        Route::get('/dashboard-reports/export/csv', [DashboardReportsAnalyticsController::class, 'exportCsv'])
            ->middleware('permission:analytics.view')->name('dashboard-reports.export-csv');
        Route::get('/dashboard-reports/export/excel', [DashboardReportsAnalyticsController::class, 'exportExcel'])
            ->middleware('permission:analytics.view')->name('dashboard-reports.export-excel');
        Route::get('/dashboard-reports/export/pdf', [DashboardReportsAnalyticsController::class, 'exportPdf'])
            ->middleware('permission:analytics.view')->name('dashboard-reports.export-pdf');

        // Analytics Alerts & Decision Center — ANOMALY REVIEW CENTER
        // (Isolation Forest findings + review queue). Former Random Forest
        // prediction lifecycle removed per thesis scope: the sole ML engine
        // is Isolation Forest payroll anomaly detection.
        Route::get('/decision-center', [AnalyticsDecisionCenterController::class, 'index'])
            ->middleware('permission:analytics.view')->name('decision-center.index');
        Route::get('/decision-center/export/csv', [AnalyticsDecisionCenterController::class, 'exportCsv'])
            ->middleware('permission:analytics.view')->name('decision-center.export.csv');
        Route::get('/decision-center/export/excel', [AnalyticsDecisionCenterController::class, 'exportExcel'])
            ->middleware('permission:analytics.view')->name('decision-center.export.excel');
        Route::get('/decision-center/export/pdf', [AnalyticsDecisionCenterController::class, 'exportPdf'])
            ->middleware('permission:analytics.view')->name('decision-center.export.pdf');
        Route::get('/decision-center/print', [AnalyticsDecisionCenterController::class, 'print'])
            ->middleware('permission:analytics.view')->name('decision-center.print');
        Route::get('/decision-center/{detection}', [AnalyticsDecisionCenterController::class, 'show'])
            ->middleware('permission:analytics.view')->name('decision-center.show');
        // Payroll Anomaly Detection — Isolation Forest (Phase 1 thesis
        // feature). A FEATURE of the existing HR Analytics Dashboard, not a
        // new module: read-only scans over released payroll history,
        // advisory results only. Static export paths precede the
        // parameterised show route, mirroring the payslip verify pattern.
        Route::get('/anomalies', [PayrollAnomalyController::class, 'index'])
            ->middleware('permission:analytics.view')->name('anomalies.index');
        Route::post('/anomalies/scan/{run}', [PayrollAnomalyController::class, 'scan'])
            ->middleware(['permission:analytics.view', 'throttle:10,1'])->name('anomalies.scan');
        Route::get('/anomalies/export/csv', [PayrollAnomalyController::class, 'exportCsv'])
            ->middleware('permission:analytics.view')->name('anomalies.export.csv');
        Route::get('/anomalies/export/excel', [PayrollAnomalyController::class, 'exportExcel'])
            ->middleware('permission:analytics.view')->name('anomalies.export.excel');
        Route::get('/anomalies/export/pdf', [PayrollAnomalyController::class, 'exportPdf'])
            ->middleware('permission:analytics.view')->name('anomalies.export.pdf');
        Route::get('/anomalies/print', [PayrollAnomalyController::class, 'print'])
            ->middleware('permission:analytics.view')->name('anomalies.print');
        Route::get('/anomalies/{detection}', [PayrollAnomalyController::class, 'show'])
            ->middleware('permission:analytics.view')->name('anomalies.show');
        Route::post('/anomalies/{detection}/review', [PayrollAnomalyController::class, 'review'])
            ->middleware('permission:analytics.view')->name('anomalies.review');
    });

    // Payroll AI Assistant chatbot — interactive, read-only, advisory-only
    // companion to the one-shot AI panels above. Open to every
    // authenticated user (employees included); WHAT it may discuss is
    // enforced per data section inside the controller/context builder
    // (same `<module>.view` permissions as the module pages, plus
    // ownership scoping for linked employees). The chat turn carries
    // free-text input, so it is throttled like the other AI endpoints.
    // No permission middleware here by design — identical convention to
    // the my.* self-service routes.
    Route::prefix('ai-assistant')->name('ai-assistant.')->group(function () {
        Route::get('/', [AiAssistantController::class, 'index'])->name('index');
        Route::post('/chat', [AiAssistantController::class, 'chat'])
            ->middleware('throttle:10,1')->name('chat');
    });
});
