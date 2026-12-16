<?php

use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\ClassroomController as AdminClassroomController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EnrollmentWorkflowController;
use App\Http\Controllers\Admin\GuardianController;
use App\Http\Controllers\Admin\QuarterController as AdminQuarterController;
use App\Http\Controllers\Admin\RosterImportController;
use App\Http\Controllers\Admin\SchoolYearController as AdminSchoolYearController;
use App\Http\Controllers\Admin\SectionController as AdminSectionController;
use App\Http\Controllers\Admin\SemesterController as AdminSemesterController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClassAnnouncementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuardianPortalController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\PublicationCorrectionController;
use App\Http\Controllers\QuarterGradebookController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\QuizTransferController;
use App\Http\Controllers\StudentClassroomController;
use App\Http\Controllers\TeacherClassroomController;
use App\Http\Controllers\TranscriptController;
use App\Http\Controllers\TranscriptVerificationController;
use App\Http\Middleware\GuardianPortal;
use App\Http\Middleware\PrivateGuardianResponse;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes: School Gradebook
|--------------------------------------------------------------------------
| All routes use dedicated controller actions so `php artisan route:cache`
| compiles cleanly in production with zero Closure routes.
*/

// Public read-only cryptographic transcript verification (no PII leakage)
Route::get('verify/{code}', [TranscriptVerificationController::class, 'show'])
    ->where('code', '[A-Za-z0-9-]+')
    ->name('transcripts.verify');

Route::middleware(['auth', 'role:teacher'])->group(function () {
    Route::get('quizzes/{quiz}/gradebook-transfer', [QuizTransferController::class, 'show'])->name('quizzes.transfer.preview');
    Route::post('quizzes/{quiz}/gradebook-transfer', [QuizTransferController::class, 'store'])->name('quizzes.transfer.import');
});

Route::middleware(PrivateGuardianResponse::class)->prefix('guardian')->name('guardian.')->group(function () {
    Route::get('access/{token}', [GuardianPortalController::class, 'access'])->where('token', '[A-Za-z0-9]{64}')->name('access');
    Route::post('access/{token}', [GuardianPortalController::class, 'redeem'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('redeem');
    Route::middleware(GuardianPortal::class)->group(function () {
        Route::get('/', [GuardianPortalController::class, 'index'])->name('index');
        Route::get('students/{student}/reports/{publication}', [GuardianPortalController::class, 'report'])->name('report');
        Route::get('students/{student}/transcripts/{semester}', [GuardianPortalController::class, 'transcript'])->name('transcript');
        Route::post('logout', [GuardianPortalController::class, 'logout'])->name('logout');
    });
});

Route::middleware(['auth', 'role:admin', PrivateGuardianResponse::class])->prefix('admin/guardians')->name('admin.guardians.')->group(function () {
    Route::get('/', [GuardianController::class, 'index'])->name('index');
    Route::post('/', [GuardianController::class, 'store'])->name('store');
    Route::get('{guardian}', [GuardianController::class, 'show'])->name('show');
    Route::post('{guardian}/students', [GuardianController::class, 'link'])->name('link');
    Route::post('{guardian}/students/{link}/revoke', [GuardianController::class, 'unlink'])->name('unlink');
    Route::post('{guardian}/access', [GuardianController::class, 'issue'])->name('issue');
    Route::post('{guardian}/revoke', [GuardianController::class, 'revoke'])->name('revoke');
});

Route::middleware(['auth', 'role:teacher'])->group(function () {
    Route::get('classes/{classroom}/quarters', [QuarterGradebookController::class, 'index'])->name('quarters.index');
    Route::post('classes/{classroom}/quarters', [QuarterGradebookController::class, 'open'])->name('quarters.open');
    Route::get('quarter-gradebooks/{book}', [QuarterGradebookController::class, 'show'])->name('quarters.show');
    Route::post('quarter-gradebooks/{book}/weights', [QuarterGradebookController::class, 'weights'])->name('quarters.weights');
    Route::post('quarter-gradebooks/{book}/roster', [QuarterGradebookController::class, 'sync'])->name('quarters.roster');
    Route::post('quarter-gradebooks/{book}/assessments', [QuarterGradebookController::class, 'assessment'])->name('quarters.assessments');
    Route::post('quarter-assessments/{assessment}/scores', [QuarterGradebookController::class, 'scores'])->name('quarters.scores');
    Route::put('quarter-assessments/{assessment}', [QuarterGradebookController::class, 'updateAssessment'])->name('quarters.assessments.update');
    Route::post('quarter-gradebooks/{book}/publish', [QuarterGradebookController::class, 'publish'])->name('quarters.publish');
    Route::post('classes/{classroom}/semester-report', [QuarterGradebookController::class, 'semester'])->name('semester.publish');
});

Route::middleware('auth')->group(function () {
    Route::get('quarter-results/{publication}', [QuarterGradebookController::class, 'quarterReport'])->name('quarters.report');
    Route::get('semester-reports/{publication}', [QuarterGradebookController::class, 'semesterReport'])->name('semester.report');
});

Route::middleware(['auth', 'role:student'])->group(function () {
    Route::get('my-grade-reports', [QuarterGradebookController::class, 'studentIndex'])->name('student.reports');
    Route::get('my-transcripts/{semester}', [TranscriptController::class, 'student'])->name('student.transcript');
    Route::get('my-attendance', [AttendanceController::class, 'studentIndex'])->name('student.attendance');
});

Route::middleware('auth')->group(function () {
    Route::get('learning/classes/{classroom}', [LearningController::class, 'index'])->name('learning.index');
    Route::get('lessons/{lesson}', [LearningController::class, 'show'])->name('lessons.show');
    Route::get('lessons/{lesson}/download', [LearningController::class, 'download'])->name('lessons.download');
    Route::middleware('role:teacher')->group(function () {
        Route::get('learning/classes/{classroom}/lessons/create', [LearningController::class, 'create'])->name('lessons.create');
        Route::post('learning/classes/{classroom}/lessons', [LearningController::class, 'store'])->name('lessons.store');
        Route::get('lessons/{lesson}/edit', [LearningController::class, 'edit'])->name('lessons.edit');
        Route::put('lessons/{lesson}', [LearningController::class, 'update'])->name('lessons.update');
        Route::post('lessons/{lesson}/publish', [LearningController::class, 'publish'])->name('lessons.publish');
        Route::get('learning/classes/{classroom}/quizzes/create', [QuizController::class, 'create'])->name('quizzes.create');
        Route::post('learning/classes/{classroom}/quizzes', [QuizController::class, 'store'])->name('quizzes.store');
        Route::get('quizzes/{quiz}/edit', [QuizController::class, 'edit'])->name('quizzes.edit');
        Route::put('quizzes/{quiz}', [QuizController::class, 'update'])->name('quizzes.update');
        Route::post('quizzes/{quiz}/publish', [QuizController::class, 'publish'])->name('quizzes.publish');
        Route::get('quizzes/{quiz}/review', [QuizController::class, 'review'])->name('quizzes.review');
        Route::post('attempts/{attempt}/release', [QuizController::class, 'release'])->name('attempts.release');
    });
    Route::middleware('role:student')->group(function () {
        Route::post('lessons/{lesson}/complete', [LearningController::class, 'complete'])->name('lessons.complete');
        Route::post('quizzes/{quiz}/start', [QuizController::class, 'start'])->name('quizzes.start');
        Route::get('attempts/{attempt}', [QuizController::class, 'showAttempt'])->name('attempts.show');
        Route::post('attempts/{attempt}/save', [QuizController::class, 'saveAttempt'])->name('attempts.save');
        Route::post('attempts/{attempt}/submit', [QuizController::class, 'saveAttempt'])->name('attempts.submit');
    });
});

// Root redirect - role aware
Route::get('/', [DashboardController::class, 'home'])->name('home');

// ============================================================
// Sign-in
// ============================================================
Route::get('login', [AuthController::class, 'showLogin'])->name('login');
Route::post('login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1')->name('login.post');

// Old sign-in links lead to the shared form. Existing form submissions still work.
foreach (['student', 'teacher', 'admin'] as $role) {
    Route::get("login/{$role}", [AuthController::class, 'redirectToLogin'])->name("login.{$role}");
    Route::post("login/{$role}", [AuthController::class, 'login'])
        ->middleware('throttle:5,1')->name("login.{$role}.submit");
}

// ============================================================
// One-time account activation
// ============================================================
Route::get('activate/{token}', [AuthController::class, 'showActivation'])->name('activate.show');
Route::post('activate/{token}', [AuthController::class, 'activate'])
    ->middleware('throttle:5,1')->name('activate.submit');

// ============================================================
// Previously issued class links still work for school-managed accounts.
// ============================================================
Route::get('register', [AuthController::class, 'redirectRegister'])->name('register');
Route::post('sign-out', [AuthController::class, 'signOut'])->name('sign-out');

// ============================================================
// Admin portal: academic setup, accounts, class assignments
// ============================================================
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::resource('school-years', AdminSchoolYearController::class)
        ->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('semesters', AdminSemesterController::class)
        ->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('quarters', AdminQuarterController::class)
        ->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('sections', AdminSectionController::class)
        ->only(['index', 'create', 'store', 'edit', 'update']);

    Route::get('teachers', [AdminAccountController::class, 'teachers'])->name('teachers');
    Route::post('teachers', [AdminAccountController::class, 'storeTeacher'])->name('teachers.store');
    Route::get('students', [AdminAccountController::class, 'students'])->name('students');
    Route::post('students', [AdminAccountController::class, 'storeStudent'])->name('students.store');
    Route::post('users/{user}/activation-link', [AdminAccountController::class, 'regenerateActivation'])
        ->name('users.activation-link');

    Route::get('roster-import', [RosterImportController::class, 'index'])->name('roster-import.index');
    Route::get('roster-import/template', [RosterImportController::class, 'template'])->name('roster-import.template');
    Route::post('roster-import/preview', [RosterImportController::class, 'preview'])->name('roster-import.preview');
    Route::get('roster-import/{batch}', [RosterImportController::class, 'show'])->name('roster-import.show');
    Route::post('roster-import/{batch}/confirm', [RosterImportController::class, 'confirm'])->name('roster-import.confirm');

    Route::get('classes', [AdminClassroomController::class, 'index'])->name('classes.index');
    Route::post('classes', [AdminClassroomController::class, 'store'])->name('classes.store');
    Route::get('classes/{classroom}', [AdminClassroomController::class, 'show'])->name('classes.show');
    Route::post('classes/{classroom}/semester', [AdminClassroomController::class, 'assignSemester'])->name('classes.semester');
    Route::post('classes/{classroom}/assign-teacher', [AdminClassroomController::class, 'assignTeacher'])
        ->name('classes.assign-teacher');
    Route::post('classes/{classroom}/enroll-student', [AdminClassroomController::class, 'enrollStudent'])
        ->name('classes.enroll-student');
    Route::get('classes/{classroom}/transfer/preview', [EnrollmentWorkflowController::class, 'previewTransfer'])
        ->name('classes.transfer.preview');
    Route::post('classes/{classroom}/transfer', [EnrollmentWorkflowController::class, 'transfer'])
        ->name('classes.transfer');
    Route::get('classes/{classroom}/rollover/preview', [EnrollmentWorkflowController::class, 'previewRollover'])
        ->name('classes.rollover.preview');
    Route::post('classes/{classroom}/rollover', [EnrollmentWorkflowController::class, 'rollover'])
        ->name('classes.rollover');
});

Route::middleware('auth')->group(function () {
    Route::get('quarter-publications/{publication}/corrections', [PublicationCorrectionController::class, 'show'])
        ->name('publication.corrections.show');
    Route::post('quarter-publications/{publication}/corrections', [PublicationCorrectionController::class, 'store'])
        ->name('publication.corrections.store');
});

// ============================================================
// Teacher portal: assigned classes, attendance, assessments, grading
// ============================================================
Route::middleware(['auth', 'role:teacher'])->group(function () {
    Route::get('teacher/announcements', [ClassAnnouncementController::class, 'teacherIndex'])->name('teacher.announcements.index');
    Route::post('teacher/announcements', [ClassAnnouncementController::class, 'store'])->name('teacher.announcements.store');

    Route::post('classes', [TeacherClassroomController::class, 'store'])->name('teacher.classes.store');
    Route::post('classes/{classroom}/invite', [TeacherClassroomController::class, 'storeInvite'])->name('teacher.invites.store');
    Route::post('invites/{invite}/revoke', [TeacherClassroomController::class, 'revokeInvite'])->name('teacher.invites.revoke');

    Route::get('dashboard', [DashboardController::class, 'teacher'])->name('teacher.dashboard');
    Route::get('classes/{classroom}', [TeacherClassroomController::class, 'show'])->name('teacher.classes.show');

    Route::get('classes/{classroom}/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('classes/{classroom}/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

    Route::post('assessments/{classroom}', [TeacherClassroomController::class, 'storeAssessment'])->name('teacher.assessments.store');
    Route::post('assessments/{assessment}/scores', [TeacherClassroomController::class, 'saveScores'])->name('teacher.assessments.scores');
    Route::post('assessments/{assessment}/publish', [TeacherClassroomController::class, 'publishAssessment'])->name('teacher.assessments.publish');
});

// ============================================================
// Student portal: enrolled classes, attendance, and own published grades
// ============================================================
Route::middleware(['auth', 'role:student'])->group(function () {
    Route::get('student/announcements', [ClassAnnouncementController::class, 'studentIndex'])->name('student.announcements.index');

    Route::post('courses/join', [StudentClassroomController::class, 'join'])->name('student.classes.join');
    Route::get('courses/join/{token}', [StudentClassroomController::class, 'showInvite'])->name('student.invites.show');
    Route::get('courses/{classroom}/attendance', [AttendanceController::class, 'studentClass'])->name('student.classes.attendance');
    Route::get('courses/{classroom}', [StudentClassroomController::class, 'show'])->name('student.classes.show');
    Route::get('results', [StudentClassroomController::class, 'results'])->name('student.results');
});
