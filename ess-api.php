<?php

use App\Modules\EssApi\Controllers\EssAttendanceController;
use App\Modules\EssApi\Controllers\EssAuthController;
use App\Modules\EssApi\Controllers\EssBenefitController;
use App\Modules\EssApi\Controllers\EssClaimController;
use App\Modules\EssApi\Controllers\EssDashboardController;
use App\Modules\EssApi\Controllers\EssLeaveController;
use App\Modules\EssApi\Controllers\EssNotificationController;
use App\Modules\EssApi\Controllers\EssPayrollController;
use App\Modules\EssApi\Controllers\EssProfileController;
use App\Modules\EssApi\Middleware\EnsureEssToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ESS Portal API (v1, STEP 8)
|--------------------------------------------------------------------------
| Consumed ONLY by the separate ESS employee-portal application over
| per-employee Sanctum bearer tokens (`ess` ability). Every endpoint
| resolves the employee from the token user — never from request input —
| and reuses the existing services and ownership policies, so no business
| rule is duplicated or weakened here. Responses use the integration JSON
| envelope, matching the Workforce API convention.
*/

// Token issuance: guest by design (the caller holds no token yet), with its
// own strict throttle on top of the service-level lockout tracking.
Route::prefix('v1/ess')->group(function () {
    Route::post('/auth/login', [EssAuthController::class, 'login'])
        ->middleware('throttle:ess-login')
        ->name('api.v1.ess.auth.login');
});

Route::prefix('v1/ess')
    ->middleware(['auth:sanctum', EnsureEssToken::class, 'throttle:ess-api'])
    ->group(function () {
        Route::post('/auth/logout', [EssAuthController::class, 'logout'])
            ->name('api.v1.ess.auth.logout');

        Route::get('/dashboard', [EssDashboardController::class, 'index'])
            ->name('api.v1.ess.dashboard');

        Route::get('/profile', [EssProfileController::class, 'show'])
            ->name('api.v1.ess.profile.show');

        Route::get('/attendance/today', [EssAttendanceController::class, 'today'])
            ->name('api.v1.ess.attendance.today');
        Route::get('/attendance/history', [EssAttendanceController::class, 'history'])
            ->name('api.v1.ess.attendance.history');
        Route::get('/attendance/calendar', [EssAttendanceController::class, 'calendar'])
            ->name('api.v1.ess.attendance.calendar');
        Route::get('/attendance/monthly', [EssAttendanceController::class, 'monthly'])
            ->name('api.v1.ess.attendance.monthly');
        Route::post('/attendance/{record}/submit', [EssAttendanceController::class, 'submit'])
            ->name('api.v1.ess.attendance.submit');

        Route::get('/payroll', [EssPayrollController::class, 'index'])
            ->name('api.v1.ess.payroll.index');
        Route::get('/payroll/{record}', [EssPayrollController::class, 'show'])
            ->name('api.v1.ess.payroll.show');
        Route::get('/payroll/{record}/pdf', [EssPayrollController::class, 'pdf'])
            ->name('api.v1.ess.payroll.pdf');

        Route::get('/leave', [EssLeaveController::class, 'index'])
            ->name('api.v1.ess.leave.index');
        Route::post('/leave', [EssLeaveController::class, 'store'])
            ->name('api.v1.ess.leave.store');
        Route::post('/leave/{leave}/cancel', [EssLeaveController::class, 'cancel'])
            ->name('api.v1.ess.leave.cancel');

        Route::get('/claims', [EssClaimController::class, 'index'])
            ->name('api.v1.ess.claims.index');
        Route::post('/claims', [EssClaimController::class, 'store'])
            ->name('api.v1.ess.claims.store');
        Route::get('/claims/{claim}', [EssClaimController::class, 'show'])
            ->name('api.v1.ess.claims.show');
        Route::post('/claims/{claim}/cancel', [EssClaimController::class, 'cancel'])
            ->name('api.v1.ess.claims.cancel');
        Route::get('/claims/documents/{document}', [EssClaimController::class, 'download'])
            ->name('api.v1.ess.claims.documents.show');

        Route::get('/benefits', [EssBenefitController::class, 'index'])
            ->name('api.v1.ess.benefits.index');
        Route::get('/benefits/{enrollment}', [EssBenefitController::class, 'show'])
            ->name('api.v1.ess.benefits.show');

        Route::get('/notifications', [EssNotificationController::class, 'index'])
            ->name('api.v1.ess.notifications.index');
        Route::post('/notifications/dismiss', [EssNotificationController::class, 'dismiss'])
            ->name('api.v1.ess.notifications.dismiss');
        Route::post('/notifications/dismiss-all', [EssNotificationController::class, 'dismissAll'])
            ->name('api.v1.ess.notifications.dismiss-all');
    });
