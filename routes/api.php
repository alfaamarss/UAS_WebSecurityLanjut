<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\GradeController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| CampusConnect REST API Routes
|--------------------------------------------------------------------------
| All routes enforce rate limiting via named throttle limiters and
| Sanctum authentication for protected resources.
*/

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth')
        ->name('api.auth.login');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware(['auth:sanctum', 'throttle:api'])
        ->name('api.auth.logout');
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    // 1. Profile Management (Strict Allowlist DTO)
    Route::get('/profile', [ProfileController::class, 'show'])->name('api.profile.show');
    Route::match(['put', 'patch'], '/profile', [ProfileController::class, 'update'])->name('api.profile.update');

    // 2. Academic Grades (Policy + Scoped Query + AuditLogger)
    Route::get('/grades', [GradeController::class, 'index'])->name('api.grades.index');
    Route::get('/grades/{grade}', [GradeController::class, 'show'])
        ->whereNumber('grade')
        ->name('api.grades.show');
    Route::match(['put', 'patch'], '/grades/{grade}', [GradeController::class, 'update'])
        ->whereNumber('grade')
        ->name('api.grades.update');

    // 3. Academic Documents (Private Storage + UUID + Policy)
    Route::get('/documents', [DocumentController::class, 'index'])->name('api.documents.index');
    Route::post('/documents', [DocumentController::class, 'store'])
        ->middleware('throttle:upload')
        ->name('api.documents.store');
    Route::get('/documents/{document}', [DocumentController::class, 'show'])
        ->whereNumber('document')
        ->name('api.documents.show');
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])
        ->whereNumber('document')
        ->name('api.documents.download');
});
