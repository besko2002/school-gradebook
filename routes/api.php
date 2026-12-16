<?php

use App\Http\Controllers\Api\AssessmentController;
use App\Http\Controllers\Api\AuthController as ApiAuthController;
use App\Http\Controllers\Api\ClassroomController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\V1\PortalApiController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Middleware\EnsureActiveApiUser;
use Illuminate\Support\Facades\Route;

// Legacy session-backed API routes (preserved for backward compatibility, zero Closure routes)
Route::middleware(['web', 'auth'])->group(function () {
    Route::post('sign-out', [ApiAuthController::class, 'signOut'])->name('api.legacy.sign-out');
    Route::get('me', [ApiAuthController::class, 'me'])->name('api.legacy.me');

    Route::apiResource('classrooms', ClassroomController::class)->only(['index', 'show', 'store']);

    Route::prefix('classrooms/{classroom}/assessments')->group(function () {
        Route::post('/', [AssessmentController::class, 'store'])->name('assessments.store');
        Route::get('{assessment}', [AssessmentController::class, 'showInClassroom']);
        Route::post('{assessment}/scores', [AssessmentController::class, 'saveScores'])->name('assessments.scores');
        Route::post('{assessment}/publish', [AssessmentController::class, 'publish'])->name('assessments.publish');
    });

    Route::get('assessments/{assessment}', [AssessmentController::class, 'show'])->name('assessments.show');
    Route::get('students/results', [StudentController::class, 'results'])->name('students.results');
});

// Versioned Sanctum Bearer Token REST API (/api/v1/*)
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('tokens', [TokenController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('tokens.store');

    Route::middleware(['auth:sanctum', EnsureActiveApiUser::class])->group(function () {
        Route::delete('tokens/current', [TokenController::class, 'destroy'])->name('tokens.destroy');
        Route::get('me', [PortalApiController::class, 'me'])->name('me');
        Route::get('classes', [PortalApiController::class, 'classes'])->name('classes.index');
        Route::get('classes/{classroom}/attendance', [PortalApiController::class, 'attendance'])->name('classes.attendance');
        Route::get('classes/{classroom}/at-risk', [PortalApiController::class, 'atRisk'])->name('classes.at-risk');
        Route::get('transcripts/{semester}', [PortalApiController::class, 'transcript'])->name('transcripts.show');
    });
});
