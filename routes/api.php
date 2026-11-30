<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\StudentController;
use App\Http\Controllers\ClinicVisitController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\FacultyController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\AiChatbotController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\GoogleAuthController;

Route::get('/organization', [OrganizationController::class, 'index']);

Route::get('/login', function () {
    $frontendUrl = rtrim((string) config('services.frontend.url', 'http://localhost:5173'), '/');

    return redirect()->away($frontendUrl . '/login');
});
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->middleware('throttle:10,1');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:10,1');
Route::post('/auth/google/exchange', [GoogleAuthController::class, 'exchange'])->middleware('throttle:10,1');
Route::post('/forgot-password/send-otp', [AuthController::class, 'sendResetOtp'])->middleware('throttle:3,1');
Route::post('/forgot-password/verify-otp', [AuthController::class, 'verifyResetOtp'])->middleware('throttle:10,1');
Route::post('/forgot-password/reset', [AuthController::class, 'resetPasswordWithOtp'])->middleware('throttle:5,1');

// Public database diagnostic and initialization routes are disabled in production.

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::put('/password', [AuthController::class, 'changePassword']);
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/clinic-visit-options', [ClinicVisitController::class, 'options']);
    Route::get('/patients/check-id', [StudentController::class, 'checkId']);
    Route::apiResource('students', StudentController::class);
    Route::apiResource('staff', StaffController::class);
    Route::apiResource('faculties', FacultyController::class);
    Route::apiResource('clinic-visits', ClinicVisitController::class);
    Route::get('/nurses', [ClinicVisitController::class, 'nurses']);
    Route::apiResource('medicines', MedicineController::class);
    Route::post('/ai-chat', [AiChatbotController::class, 'chat']);
    Route::get('/reports/monthly', [ReportController::class, 'monthly']);

    // Organization Management (Database-backed)
    Route::post('/organization/members', [OrganizationController::class, 'saveMember']);
    Route::put('/organization/members/{id}', [OrganizationController::class, 'saveMember']);
    Route::delete('/organization/members/{id}', [OrganizationController::class, 'deleteMember']);
    Route::post('/organization/reset', [OrganizationController::class, 'resetDefaults']);
    Route::put('/organization/categories/{category}', [OrganizationController::class, 'updateCategory']);
});
