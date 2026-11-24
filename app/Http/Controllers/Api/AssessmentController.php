<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\User;
use App\Http\Requests\CreateAssessmentRequest;
use App\Http\Requests\SaveScoresRequest;
use App\Http\Requests\PublishAssessmentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AssessmentController extends Controller
{
    /**
     * List assessments for a class.
     */
    public function index(Classroom $classroom): JsonResponse
    {
        $this->authorize('view', $classroom);

        $assessments = $classroom->assessments()
            ->when(auth()->user()->role === 'student', fn ($query) => $query->where('status', 'published'))
            ->with(['classroom.teacher', 'grades' => fn ($query) => $query
                ->when(auth()->user()->role === 'student', fn ($grades) => $grades->where('student_id', auth()->id()))])
            ->get();

        return response()->json($assessments);
    }

    /**
     * Teacher creates an assessment.
     * Snapshots the current active roster into grade rows in one transaction.
     * Students enrolled later are eligible for future assessments only.
     */
    public function store(CreateAssessmentRequest $request, Classroom $classroom): JsonResponse
    {
        $user = auth()->user();

        // Teachers can manage assessments only in their own courses.
        if ($user->role !== 'teacher' || $classroom->teacher_id !== $user->id) {
            abort(403, 'You are not assigned to this classroom.');
        }

        $data = $request->validated();
        $data['class_id'] = $classroom->id;
        $data['teacher_id'] = $user->id;
        $data['status'] = 'draft';

        $assessment = DB::transaction(function () use ($data, $classroom) {
            $assessment = Assessment::create($data);

            // Snapshot the current active enrollments
            $activeEnrollments = $classroom->enrollments()
                ->where('status', 'active')
                ->get();

            foreach ($activeEnrollments as $enrollment) {
                Grade::create([
                    'assessment_id' => $assessment->id,
                    'student_id' => $enrollment->student_id,
                    'score' => null, // ungraded
                ]);
            }

            return $assessment;
        });

        return response()->json($assessment, 201)->withHeaders([
            'Location' => route('assessments.show', $assessment->id),
        ]);
    }

    /**
     * Teacher enters or updates scores while assessment is a draft.
     * Uses PostgreSQL row lock on the assessment row.
     */
    public function saveScores(SaveScoresRequest $request, Classroom $classroom, Assessment $assessment): JsonResponse
    {
        if ($assessment->class_id !== $classroom->id) {
            abort(404, 'Assessment not found in this classroom.');
        }

        $this->authorize('saveGrades', $assessment);

        DB::transaction(function () use ($request, $assessment) {
            // Acquire assessment row lock in PostgreSQL
            $lockedAssessment = \App\Actions\LockAssessment::handle($assessment, true);

            if ($lockedAssessment->status !== 'draft') {
                abort(422, 'Cannot modify scores on a published assessment.');
            }

            $gradesData = $request->validated('grades');
            $maxScore = $lockedAssessment->max_score;

            // Roster snapshot IDs
            $rosterStudentIds = $lockedAssessment->grades()->pluck('student_id')->toArray();

            // Validate all entries before writing: reject whole batch if any is invalid
            foreach ($gradesData as $gradeEntry) {
                $studentId = $gradeEntry['student_id'];
                $score = $gradeEntry['score'];

                if (!in_array($studentId, $rosterStudentIds)) {
                    abort(422, "Student #{$studentId} is not in the assessment roster.");
                }

                if ($score < 0 || $score > $maxScore) {
                    abort(422, "Score must be between 0 and {$maxScore}.");
                }
            }

            // Update existing roster rows only
            foreach ($gradesData as $gradeEntry) {
                Grade::where('assessment_id', $lockedAssessment->id)
                    ->where('student_id', $gradeEntry['student_id'])
                    ->update([
                        'score' => $gradeEntry['score'],
                        'graded_at' => now(),
                        'graded_by' => auth()->id(),
                        'manual_score_at' => now()->toIso8601String(),
                    ]);
            }
        });

        return response()->json(['message' => 'Scores saved successfully']);
    }

    /**
     * Teacher publishes the assessment.
     * Acquires the same PostgreSQL row lock on the assessment row.
     * Completeness check under lock:
     * - draft status
     * - non-empty roster snapshot
     * - all snapshot students have a non-null score
     * Repeated publish returns existing result without modifying publisher or timestamp.
     */
    public function publish(PublishAssessmentRequest $request, Classroom $classroom, Assessment $assessment): JsonResponse
    {
        if ($assessment->class_id !== $classroom->id) {
            abort(404, 'Assessment not found in this classroom.');
        }

        $this->authorize('publish', $assessment);

        $result = DB::transaction(function () use ($assessment) {
            // Acquire assessment row lock
            $lockedAssessment = \App\Actions\LockAssessment::handle($assessment);
            \App\Actions\LockAssessment::individualPublication($lockedAssessment);

            // If already published, return existing result without state change
            if ($lockedAssessment->status === 'published') {
                return $lockedAssessment;
            }

            if ($lockedAssessment->status !== 'draft') {
                abort(422, 'Cannot publish an assessment that is not in draft status.');
            }

            // Stored roster from snapshot
            $rosterStudentIds = $lockedAssessment->grades()->pluck('student_id')->toArray();

            if (empty($rosterStudentIds)) {
                abort(422, 'Cannot publish: the assessment has an empty roster.');
            }

            // Completeness check: all students in snapshot must have non-null score
            $gradedStudentIds = $lockedAssessment->grades()
                ->whereNotNull('score')
                ->pluck('student_id')
                ->toArray();

            $missingScores = array_diff($rosterStudentIds, $gradedStudentIds);

            if (!empty($missingScores)) {
                $missingNames = User::whereIn('id', $missingScores)->pluck('name')->implode(', ');
                abort(422, "Cannot publish: the following students have no score: {$missingNames}");
            }

            // All checks passed - publish atomically
            $now = now();
            $publisherId = auth()->id();

            $lockedAssessment->status = 'published';
            $lockedAssessment->published_at = $lockedAssessment->published_at ?? $now;
            $lockedAssessment->published_by = $lockedAssessment->published_by ?? $publisherId;
            $lockedAssessment->save();

            return $lockedAssessment;
        });

        return response()->json([
            'message' => 'Assessment published successfully',
            'published_at' => $result->published_at,
        ]);
    }

    /**
     * Show a single assessment.
     */
    public function show(Assessment $assessment): JsonResponse
    {
        $this->authorize('view', $assessment);

        if (auth()->user()->role === 'student') {
            $assessment->load([
                'classroom.teacher:id,name',
                'grades' => fn ($query) => $query->where('student_id', auth()->id()),
            ]);
        } else {
            $assessment->load(['classroom.teacher', 'grades.student']);
        }

        return response()->json($assessment);
    }

    public function showInClassroom(Classroom $classroom, Assessment $assessment): JsonResponse
    {
        abort_unless($assessment->class_id === $classroom->id, 404);

        return $this->show($assessment);
    }

}
