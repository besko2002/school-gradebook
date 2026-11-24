<?php

use App\Http\Controllers\Api\AssessmentController;
use App\Http\Controllers\Api\ClassroomController;
use App\Http\Controllers\Api\StudentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::post('sign-out', function (Request $request) {
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out successfully']);
    });
    Route::get('me', fn (Request $request) => $request->user());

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
