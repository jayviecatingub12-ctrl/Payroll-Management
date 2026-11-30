<?php

use App\Modules\Integration\Controllers\WorkforceApiController;
use App\Modules\Integration\Middleware\WorkforceApiToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ESS Portal API (v1, STEP 8)
|--------------------------------------------------------------------------
| Separate route file for the employee-portal token API. Required here so it
| loads inside the framework `api` middleware group with JSON error
| rendering, exactly like the Workforce integration routes below.
*/
require __DIR__.'/ess-api.php';

/*
|--------------------------------------------------------------------------
| Workforce Integration API (v1)
|--------------------------------------------------------------------------
| Consumed ONLY by the external Workforce Management System. Bearer token
| auth (WORKFORCE_API_TOKEN) + framework rate limiting on every route.
| Responses always use the integration JSON envelope.
*/

Route::prefix('v1/workforce')
    ->middleware(['throttle:api', WorkforceApiToken::class])
    ->group(function () {
        Route::get('/health', [WorkforceApiController::class, 'health'])
            ->name('api.v1.workforce.health');

        Route::post('/employees', [WorkforceApiController::class, 'provisionEmployee'])
            ->name('api.v1.workforce.employees.provision');

        Route::get('/employees/{reference}', [WorkforceApiController::class, 'showEmployee'])
            ->where('reference', '[A-Za-z0-9\-_]+')
            ->name('api.v1.workforce.employees.show');

        Route::get('/employees/{reference}/leave', [WorkforceApiController::class, 'approvedLeave'])
            ->where('reference', '[A-Za-z0-9\-_]+')
            ->name('api.v1.workforce.employees.leave');

        // Bulk approved-leave lookup for roster pages (same contract as the
        // single-employee endpoint, one round trip for up to 100 numbers).
        Route::get('/leaves/approved', [WorkforceApiController::class, 'approvedLeaveBulk'])
            ->name('api.v1.workforce.leaves.approved');

        Route::post('/attendance/time-in', [WorkforceApiController::class, 'timeIn'])
            ->name('api.v1.workforce.attendance.time-in');

        Route::post('/attendance/time-out', [WorkforceApiController::class, 'timeOut'])
            ->name('api.v1.workforce.attendance.time-out');

        // STEP 26 — Workforce → Payroll approved-leave sync (authoritative
        // Workforce approval → Payroll Attendance & Timekeeping consumption).
        Route::post('/leave/sync', [WorkforceApiController::class, 'syncLeave'])
            ->name('api.v1.workforce.leave.sync');

        Route::get('/sync-status/{reference}', [WorkforceApiController::class, 'syncStatus'])
            ->where('reference', '[A-Za-z0-9\-_]+')
            ->name('api.v1.workforce.sync-status');
    });
