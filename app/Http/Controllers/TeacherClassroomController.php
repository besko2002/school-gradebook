<?php

namespace App\Http\Controllers;

use App\Actions\DetectAtRiskStudents;
use App\Actions\LockAssessment;
use App\Models\Assessment;
use App\Models\ClassInvite;
use App\Models\Classroom;
use App\Models\Grade;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeacherClassroomController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'semester' => 'required|string|max:255',
            'code' => 'nullable|string|max:64|unique:classes,code',
            'section_id' => 'nullable|exists:sections,id',
            'credit_hours' => 'nullable|numeric|min:0.25|max:20',
        ]);

        $classroom = Classroom::create([
            'name' => $data['name'],
            'semester' => $data['semester'],
            'code' => $data['code'] ?? Str::upper(Str::random(8)),
            'section_id' => $data['section_id'] ?? null,
            'credit_hours' => $data['credit_hours'] ?? 1.00,
            'teacher_id' => $request->user()->id,
        ]);

        return redirect()->route('teacher.dashboard')->with('success', "Course '{$classroom->name}' created.");
    }

    public function show(Request $request, Classroom $classroom, DetectAtRiskStudents $atRiskDetector)
    {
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

        $atRisk = $atRiskDetector->forClassroom($classroom);

        return view('teacher.course', [
            'classroom' => $classroom,
            'assessmentGroups' => $assessments->groupBy('category'),
            'needsGrading' => $needsGrading,
            'atRiskSummary' => $atRisk['summary'],
            'atRiskStudents' => array_values(array_filter($atRisk['students'], fn (array $row) => $row['risk_level'] !== 'low')),
        ]);
    }

    public function storeInvite(Request $request, Classroom $classroom): Response
    {
        abort_unless($classroom->teacher_id === $request->user()->id, 403);

        [$token, $invite] = DB::transaction(function () use ($request, $classroom) {
            $locked = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->teacher_id === $request->user()->id, 403);

            $token = Str::random(48);
            ClassInvite::where('class_id', $locked->id)
                ->whereNull('revoked_at')
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $invite = ClassInvite::create([
                'class_id' => $locked->id,
                'teacher_id' => $request->user()->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);

            return [$token, $invite];
        });

        // Render directly with private/no-store headers: never flash raw invite tokens into session storage.
        return response()->view('teacher.invite-issued', [
            'classroom' => $classroom,
            'invite' => $invite,
            'inviteUrl' => route('student.invites.show', ['token' => $token]),
        ])
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Frame-Options', 'DENY');
    }

    public function revokeInvite(Request $request, ClassInvite $invite): RedirectResponse
    {
        DB::transaction(function () use ($request, $invite) {
            $classroom = Classroom::whereKey($invite->class_id)->lockForUpdate()->firstOrFail();
            // Authorization follows the current class teacher, not the original invite issuer.
            abort_unless($classroom->teacher_id === $request->user()->id, 403);

            $lockedInvite = ClassInvite::whereKey($invite->id)->lockForUpdate()->firstOrFail();
            if (!$lockedInvite->accepted_at) {
                $lockedInvite->revoked_at = now();
                $lockedInvite->save();
            }
        });

        return back()->with('success', 'Invite revoked.');
    }

    public function storeAssessment(Request $request, Classroom $classroom): RedirectResponse
    {
        if ($classroom->teacher_id !== $request->user()->id) {
            abort(403);
        }

        $data = $request->validate([
            'title' => 'required|string|min:3|max:255',
            'max_score' => 'required|integer|min:1',
            'category' => ['sometimes', 'required', Rule::in(array_keys(Assessment::CATEGORIES))],
        ]);

        DB::transaction(function () use ($data, $request, $classroom) {
            $locked = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->teacher_id === $request->user()->id, 403);

            $assessment = Assessment::create([
                ...$data,
                'status' => 'draft',
                'class_id' => $locked->id,
                // Author metadata: keeps the teacher who created the assessment.
                'teacher_id' => $request->user()->id,
            ]);

            // Snapshot the active roster at creation time.
            $locked->enrollments()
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
    }

    public function saveScores(Request $request, Assessment $assessment): RedirectResponse
    {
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
            $locked = LockAssessment::handle($assessment, true);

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
    }

    public function publishAssessment(Request $request, Assessment $assessment): RedirectResponse
    {
        // Authorization follows the current class assignment, not the original author.
        if ($assessment->classroom->teacher_id !== $request->user()->id) {
            abort(403);
        }

        DB::transaction(function () use ($request, $assessment) {
            $locked = LockAssessment::handle($assessment);
            LockAssessment::individualPublication($locked);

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
    }
}
