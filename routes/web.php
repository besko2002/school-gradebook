<?php

use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\ClassroomController as AdminClassroomController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\QuarterController as AdminQuarterController;
use App\Http\Controllers\Admin\SchoolYearController as AdminSchoolYearController;
use App\Http\Controllers\Admin\SectionController as AdminSectionController;
use App\Http\Controllers\Admin\SemesterController as AdminSemesterController;
use App\Http\Controllers\AuthController;
use App\Models\Assessment;
use App\Models\ClassInvite;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\QuizTransferController;

Route::middleware(['auth', 'role:teacher'])->group(function () {
    Route::get('quizzes/{quiz}/gradebook-transfer', [QuizTransferController::class, 'show'])->name('quizzes.transfer.preview');
    Route::post('quizzes/{quiz}/gradebook-transfer', [QuizTransferController::class, 'store'])->name('quizzes.transfer.import');
});
use App\Http\Controllers\QuarterGradebookController;
use App\Http\Controllers\Admin\GuardianController;
use App\Http\Controllers\GuardianPortalController;
use App\Http\Middleware\{GuardianPortal, PrivateGuardianResponse};

Route::middleware(PrivateGuardianResponse::class)->prefix('guardian')->name('guardian.')->group(function () {
    Route::get('access/{token}', [GuardianPortalController::class, 'access'])->where('token', '[A-Za-z0-9]{64}')->name('access');
    Route::post('access/{token}', [GuardianPortalController::class, 'redeem'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('redeem');
    Route::middleware(GuardianPortal::class)->group(function () {
        Route::get('/', [GuardianPortalController::class, 'index'])->name('index');
        Route::get('students/{student}/reports/{publication}', [GuardianPortalController::class, 'report'])->name('report');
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
Route::get('my-grade-reports', [QuarterGradebookController::class, 'studentIndex'])->middleware(['auth', 'role:student'])->name('student.reports');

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

/*
|--------------------------------------------------------------------------
| Web Routes: School Gradebook
|--------------------------------------------------------------------------
| Session-based authentication with CSRF protection for Blade workflows.
*/

// Root redirect - role aware
Route::get('/', function () {
    if (!auth()->check()) {
        return redirect()->route('login');
    }

    return match (auth()->user()->role) {
        'admin' => redirect()->route('admin.dashboard'),
        'teacher' => redirect()->route('teacher.dashboard'),
        default => redirect()->route('student.results'),
    };
});

// ============================================================
// Sign-in portals
// ============================================================
Route::get('login', [AuthController::class, 'showLoginChooser'])->name('login');
Route::get('login/student', [AuthController::class, 'showStudentLogin'])->name('login.student');
Route::get('login/teacher', [AuthController::class, 'showTeacherLogin'])->name('login.teacher');
Route::get('login/admin', [AuthController::class, 'showAdminLogin'])->name('login.admin');

Route::post('login/student', [AuthController::class, 'loginStudent'])
    ->middleware('throttle:5,1')->name('login.student.submit');
Route::post('login/teacher', [AuthController::class, 'loginTeacher'])
    ->middleware('throttle:5,1')->name('login.teacher.submit');
Route::post('login/admin', [AuthController::class, 'loginAdmin'])
    ->middleware('throttle:5,1')->name('login.admin.submit');

// Legacy email-based sign-in, preserved for existing teacher and student accounts.
Route::post('login', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'password' => 'required',
    ]);

    $user = User::where('email', $request->email)->first();

    if ($user && $user->is_active && in_array($user->role, ['teacher', 'student'], true)
        && (Hash::check($request->password, $user->password_hash) || password_verify($request->password, $user->password_hash))) {
        auth()->login($user);
        $request->session()->regenerate();
        return redirect()->intended('/');
    }

    return back()->withInput()->with('error', 'Invalid email or password.');
})->middleware('throttle:5,1')->name('login.post');

// ============================================================
// One-time account activation
// ============================================================
Route::get('activate/{token}', [AuthController::class, 'showActivation'])->name('activate.show');
Route::post('activate/{token}', [AuthController::class, 'activate'])
    ->middleware('throttle:5,1')->name('activate.submit');

// ============================================================
// Legacy self-registration and class invites (preserved)
// ============================================================
// Kept available until the school-managed workflow passes end-to-end
// verification. Existing teachers and students keep using invites.
Route::get('register', function (Request $request) {
    $token = $request->query('invite');
    if (!is_string($token)) $token = null;
    $invite = $token ? ClassInvite::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->whereNull('accepted_at')->where('expires_at', '>', now())->first() : null;
    if (auth()->check()) {
        if (auth()->user()->role === 'student' && $invite) {
            return redirect()->route('student.invites.show', ['token' => $token]);
        }
        return redirect('/');
    }
    return view('auth.register', ['invite' => $invite, 'classroom' => $invite?->classroom]);
})->name('register');

Route::post('register', function (Request $request) {
    if (auth()->check()) return redirect('/');
    $data = $request->validate([
        'name' => 'required|string|max:255',
        'email' => 'required|email|max:255|unique:users,email',
        'password' => 'required|string|min:8|confirmed',
        'invite_token' => 'nullable|string',
    ]);

    $user = DB::transaction(function () use ($data) {
        $invite = null;
        if (!empty($data['invite_token'])) {
            $invite = ClassInvite::where('token_hash', hash('sha256', $data['invite_token']))->lockForUpdate()->first();
            if (!$invite || !$invite->isUsable()) {
                abort(422, 'This class invite is invalid, expired, revoked, or already used.');
            }
        }

        $student = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password_hash' => Hash::make($data['password']),
            'role' => 'student',
            'is_active' => true,
        ]);

        if ($invite) {
            Enrollment::firstOrCreate(
                ['class_id' => $invite->class_id, 'student_id' => $student->id],
                ['status' => 'active']
            );
            $invite->accepted_at = now();
            $invite->save();
        }

        return $student;
    });

    auth()->login($user);
    $request->session()->regenerate();
    return redirect()->route('student.results')->with('success', 'Your student account is ready.');
})->name('register.post');

Route::post('sign-out', function () {
    auth()->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect()->route('login');
})->name('sign-out');

// ============================================================
// Admin portal: academic setup, accounts, class assignments
// ============================================================
Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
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

    Route::get('classes', [AdminClassroomController::class, 'index'])->name('classes.index');
    Route::post('classes', [AdminClassroomController::class, 'store'])->name('classes.store');
    Route::get('classes/{classroom}', [AdminClassroomController::class, 'show'])->name('classes.show');
    Route::post('classes/{classroom}/semester', [AdminClassroomController::class, 'assignSemester'])->name('classes.semester');
    Route::post('classes/{classroom}/assign-teacher', [AdminClassroomController::class, 'assignTeacher'])
        ->name('classes.assign-teacher');
    Route::post('classes/{classroom}/enroll-student', [AdminClassroomController::class, 'enrollStudent'])
        ->name('classes.enroll-student');
});

// ============================================================
// Teacher portal: assigned classes, assessments, grading
// ============================================================
Route::middleware('role:teacher')->group(function () {
    Route::post('classes', function (Request $request) {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'semester' => 'required|string|max:255',
            'code' => 'nullable|string|max:64|unique:classes,code',
            'section_id' => 'nullable|exists:sections,id',
        ]);
        $classroom = Classroom::create([
            'name' => $data['name'],
            'semester' => $data['semester'],
            'code' => $data['code'] ?? Str::upper(Str::random(8)),
            'section_id' => $data['section_id'] ?? null,
            'teacher_id' => $request->user()->id,
        ]);
        return redirect()->route('teacher.dashboard')->with('success', "Course '{$classroom->name}' created.");
    })->name('teacher.classes.store');

    Route::post('classes/{classroom}/invite', function (Request $request, Classroom $classroom) {
        abort_unless($classroom->teacher_id === $request->user()->id, 403);
        $token = Str::random(48);
        ClassInvite::where('class_id', $classroom->id)->whereNull('revoked_at')->whereNull('accepted_at')
            ->where('expires_at', '>', now())->update(['revoked_at' => now(), 'updated_at' => now()]);
        ClassInvite::create([
            'class_id' => $classroom->id,
            'teacher_id' => $request->user()->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);
        return back()->with('success', 'Invite created. It expires in 7 days.')->with('invite_url', route('register', ['invite' => $token]));
    })->name('teacher.invites.store');

    Route::post('invites/{invite}/revoke', function (Request $request, ClassInvite $invite) {
        abort_unless($invite->teacher_id === $request->user()->id, 403);
        if (!$invite->accepted_at) {
            $invite->revoked_at = now();
            $invite->save();
        }
        return back()->with('success', 'Invite revoked.');
    })->name('teacher.invites.revoke');

    Route::get('dashboard', function (Request $request) {
        $user = $request->user();
        $classrooms = Classroom::where('teacher_id', $user->id)
            ->with(['enrollments.student', 'assessments.grades.student', 'assessments.classroom', 'section'])
            ->get();
        $drafts = $classrooms->flatMap->assessments->where('status', 'draft')->values();
        foreach ($classrooms as $classroom) {
            $classroom->setRelation('activeInvite', ClassInvite::where('class_id', $classroom->id)
                ->whereNull('revoked_at')->whereNull('accepted_at')->where('expires_at', '>', now())->latest()->first());
        }

        return view('teacher.dashboard', [
            'classrooms' => $classrooms,
            'drafts' => $drafts,
            'user' => $user,
        ]);
    })->name('teacher.dashboard');

    Route::get('classes/{classroom}', function (Request $request, Classroom $classroom) {
        abort_unless($classroom->teacher_id === $request->user()->id, 403);
        $classroom->load(['teacher', 'enrollments.student', 'assessments.grades.student', 'section']);
        $classroom->setRelation('activeInvite', ClassInvite::where('class_id', $classroom->id)
            ->whereNull('revoked_at')->whereNull('accepted_at')->where('expires_at', '>', now())->latest()->first());
        $needsGrading = $request->boolean('needs_grading');
        $assessments = $classroom->assessments->whereNull('quarter_gradebook_id');
        if ($needsGrading) {
            $assessments = $assessments->filter(fn (Assessment $assessment) =>
                $assessment->status === 'draft' && $assessment->grades->whereNull('score')->isNotEmpty()
            );
        }

        return view('teacher.course', [
            'classroom' => $classroom,
            'assessmentGroups' => $assessments->groupBy('category'),
            'needsGrading' => $needsGrading,
        ]);
    })->name('teacher.classes.show');

    Route::post('assessments/{classroom}', function (Request $request, Classroom $classroom) {
        if ($classroom->teacher_id !== $request->user()->id) {
            abort(403);
        }

        $data = $request->validate([
            'title' => 'required|string|min:3|max:255',
            'max_score' => 'required|integer|min:1',
            'category' => ['sometimes', 'required', \Illuminate\Validation\Rule::in(array_keys(Assessment::CATEGORIES))],
        ]);

        DB::transaction(function () use ($data, $request, $classroom) {
            $assessment = Assessment::create([
                ...$data,
                'status' => 'draft',
                'class_id' => $classroom->id,
                // Author metadata: keeps the teacher who created the assessment.
                'teacher_id' => $request->user()->id,
            ]);

            // Snapshot the active roster at creation time.
            $classroom->enrollments()
                ->where('status', 'active')
                ->each(function ($enrollment) use ($assessment) {
                    Grade::create([
                        'assessment_id' => $assessment->id,
                        'student_id' => $enrollment->student_id,
                        'score' => null,
                    ]);
                });
        });

        return back()->with('success', "Assessment '{$request->title}' created with snapshot roster.");
    })->name('teacher.assessments.store');

    Route::post('assessments/{assessment}/scores', function (Request $request, Assessment $assessment) {
        // Authorization follows the current class assignment, not the original author.
        if ($assessment->classroom->teacher_id !== $request->user()->id) {
            abort(403);
        }

        $request->validate([
            'grades' => 'required|array|min:1',
            'grades.*.student_id' => 'required|exists:users,id,role,student',
            'grades.*.score' => 'nullable|integer',
        ]);

        DB::transaction(function () use ($request, $assessment) {
            $locked = \App\Actions\LockAssessment::handle($assessment, true);

            if ($locked->status !== 'draft') {
                abort(422, 'Cannot modify scores of a published assessment.');
            }

            $maxScore = $locked->max_score;
            $rosterIds = $locked->grades()->pluck('student_id')->toArray();

            foreach ($request->grades as $entry) {
                if (!in_array($entry['student_id'], $rosterIds)) {
                    abort(422, 'Student not on assessment roster.');
                }

                if (isset($entry['score']) && ($entry['score'] < 0 || $entry['score'] > $maxScore)) {
                    abort(422, "Score must be between 0 and {$maxScore}");
                }
            }

            foreach ($request->grades as $entry) {
                if (isset($entry['score']) && $entry['score'] !== '') {
                    Grade::where('assessment_id', $locked->id)
                        ->where('student_id', $entry['student_id'])
                        ->update([
                            'score' => (int) $entry['score'],
                            'graded_at' => now(),
                            'graded_by' => auth()->id(),
                            'manual_score_at' => now()->toIso8601String(),
                        ]);
                }
            }
        });

        return back()->with('success', "Scores saved successfully for {$assessment->title}.");
    })->name('teacher.assessments.scores');

    Route::post('assessments/{assessment}/publish', function (Request $request, Assessment $assessment) {
        // Authorization follows the current class assignment, not the original author.
        if ($assessment->classroom->teacher_id !== $request->user()->id) {
            abort(403);
        }

        DB::transaction(function () use ($request, $assessment) {
            $locked = \App\Actions\LockAssessment::handle($assessment);
            \App\Actions\LockAssessment::individualPublication($locked);

            if ($locked->status === 'published') {
                return;
            }

            $rosterCount = $locked->grades()->count();
            if ($rosterCount === 0) {
                abort(422, 'Cannot publish: assessment roster is empty.');
            }

            $missingCount = $locked->grades()->whereNull('score')->count();
            if ($missingCount > 0) {
                abort(422, 'Cannot publish: some students do not have grades entered.');
            }

            $locked->status = 'published';
            $locked->published_at = now();
            $locked->published_by = $request->user()->id;
            $locked->save();
        });

        return back()->with('success', "Assessment '{$assessment->title}' published successfully!");
    })->name('teacher.assessments.publish');
});

// ============================================================
// Student portal: enrolled classes and own published grades
// ============================================================
Route::middleware('role:student')->group(function () {
    Route::post('courses/join', function (Request $request) {
        $data = $request->validate(['invite_token' => 'required|string']);
        $token = trim($data['invite_token']);
        if (filter_var($token, FILTER_VALIDATE_URL)) {
            parse_str((string) parse_url($token, PHP_URL_QUERY), $query);
            $token = is_string($query['invite'] ?? null) ? $query['invite'] : '';
        }
        if ($token === '') abort(422, 'Enter a valid teacher invite link or token.');
        $invite = DB::transaction(function () use ($token, $request) {
            $invite = ClassInvite::where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (!$invite || !$invite->isUsable()) {
                abort(422, 'This class invite is invalid, expired, revoked, or already used.');
            }
            Enrollment::firstOrCreate(['class_id' => $invite->class_id, 'student_id' => $request->user()->id], ['status' => 'active']);
            $invite->accepted_at = now();
            $invite->save();
            return $invite;
        });
        return redirect()->route('student.classes.show', $invite->class_id)->with('success', 'You joined the course.');
    })->name('student.classes.join');

    Route::get('courses/{classroom}', function (Request $request, Classroom $classroom) {
        $enrolled = $classroom->enrollments()->where('student_id', $request->user()->id)->where('status', 'active')->exists();
        abort_unless($enrolled, 403);
        $classroom->load('teacher');
        $grades = $classroom->assessments()->whereNull('quarter_gradebook_id')->where('status', 'published')->with(['grades' => fn ($query) => $query->where('student_id', $request->user()->id)])->get()
            ->flatMap(fn ($assessment) => $assessment->grades->map(fn ($grade) => [
                'assessment_id' => $assessment->id, 'title' => $assessment->title, 'max_score' => $assessment->max_score,
                'score' => $grade->score, 'published_at' => $assessment->published_at,
                'category' => $assessment->category,
            ]))->values();

        $scoredGrades = $grades->whereNotNull('score');
        $gradeGroups = $scoredGrades->groupBy('category');
        $earnedPoints = $scoredGrades->sum('score');
        $possiblePoints = $scoredGrades->sum('max_score');

        return view('student.course', compact('classroom', 'gradeGroups', 'earnedPoints', 'possiblePoints'));
    })->name('student.classes.show');

    Route::get('courses/join/{token}', function (Request $request, string $token) {
        $invite = ClassInvite::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->whereNull('accepted_at')->where('expires_at', '>', now())->first();
        abort_unless($invite, 404);
        return redirect()->route('student.results', ['invite' => $token]);
    })->name('student.invites.show');

    Route::get('results', function (Request $request) {
        $user = $request->user();

        $classrooms = Classroom::whereHas('enrollments', fn ($query) => $query->where('student_id', $user->id)->where('status', 'active'))
            ->with('teacher')->get();

        $publishedAssessments = Assessment::whereNull('quarter_gradebook_id')->where('status', 'published')
            ->whereHas('grades', function ($query) use ($user) {
                $query->where('student_id', $user->id);
            })
            // Only grades from classes the student is actively enrolled in.
            ->whereHas('classroom.enrollments', function ($query) use ($user) {
                $query->where('student_id', $user->id)->where('status', 'active');
            })
            ->with(['classroom', 'grades' => fn ($query) => $query->where('student_id', $user->id)])
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();

        $grades = $publishedAssessments->map(function ($assessment) {
            $grade = $assessment->grades->first();
            return [
                'assessment_id' => $assessment->id,
                'title' => $assessment->title,
                'max_score' => $assessment->max_score,
                'score' => $grade ? $grade->score : null,
                'published_at' => $assessment->published_at,
                'course_name' => $assessment->classroom->name,
            ];
        });

        return view('student.dashboard', [
            'grades' => $grades,
            'classrooms' => $classrooms,
            'user' => $user,
        ]);
    })->name('student.results');
});
