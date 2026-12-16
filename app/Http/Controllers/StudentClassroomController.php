<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\ClassInvite;
use App\Models\Classroom;
use App\Models\Enrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentClassroomController extends Controller
{
    public function join(Request $request): RedirectResponse
    {
        $data = $request->validate(['invite_token' => 'required|string']);
        $token = trim($data['invite_token']);
        if (filter_var($token, FILTER_VALIDATE_URL)) {
            parse_str((string) parse_url($token, PHP_URL_QUERY), $query);
            $path = (string) parse_url($token, PHP_URL_PATH);
            $token = match (true) {
                is_string($query['invite'] ?? null) => $query['invite'],
                preg_match('~/courses/join/([A-Za-z0-9_-]+)$~', $path, $matches) === 1 => $matches[1],
                default => '',
            };
        }
        if ($token === '') {
            abort(422, 'Enter a valid teacher invite link or token.');
        }

        $invite = DB::transaction(function () use ($token, $request) {
            $invite = ClassInvite::where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (!$invite || !$invite->isUsable()) {
                abort(422, 'This class invite is invalid, expired, revoked, or already used.');
            }

            $enrollment = Enrollment::where('class_id', $invite->class_id)
                ->where('student_id', $request->user()->id)
                ->lockForUpdate()
                ->first();

            if ($enrollment) {
                if ($enrollment->status !== 'active') {
                    $enrollment->status = 'active';
                    if (array_key_exists('dropped_at', $enrollment->getAttributes())) {
                        $enrollment->dropped_at = null;
                    }
                    $enrollment->updated_at = now();
                    $enrollment->save();
                }
            } else {
                Enrollment::create([
                    'class_id' => $invite->class_id,
                    'student_id' => $request->user()->id,
                    'status' => 'active',
                ]);
            }

            $invite->accepted_at = now();
            $invite->save();

            return $invite;
        });

        return redirect()->route('student.classes.show', $invite->class_id)->with('success', 'You joined the course.');
    }

    public function show(Request $request, Classroom $classroom)
    {
        $enrolled = $classroom->enrollments()
            ->where('student_id', $request->user()->id)
            ->where('status', 'active')
            ->exists();
        abort_unless($enrolled, 403);

        $classroom->load('teacher');
        $grades = $classroom->assessments()
            ->whereNull('quarter_gradebook_id')
            ->where('status', 'published')
            ->with(['grades' => fn ($query) => $query->where('student_id', $request->user()->id)])
            ->get()
            ->flatMap(fn ($assessment) => $assessment->grades->map(fn ($grade) => [
                'assessment_id' => $assessment->id,
                'title' => $assessment->title,
                'max_score' => $assessment->max_score,
                'score' => $grade->score,
                'published_at' => $assessment->published_at,
                'category' => $assessment->category,
            ]))
            ->values();

        $scoredGrades = $grades->whereNotNull('score');
        $gradeGroups = $scoredGrades->groupBy('category');
        $earnedPoints = $scoredGrades->sum('score');
        $possiblePoints = $scoredGrades->sum('max_score');

        return view('student.course', compact('classroom', 'gradeGroups', 'earnedPoints', 'possiblePoints'));
    }

    public function showInvite(Request $request, string $token): RedirectResponse
    {
        $invite = ClassInvite::where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->first();
        abort_unless($invite, 404);

        return redirect()->route('student.results', ['view' => 'join', 'invite' => $token]);
    }

    public function results(Request $request)
    {
        $user = $request->user();

        $portalSection = $request->query('view', $request->has('invite') ? 'join' : 'courses');
        $pageTitle = match ($portalSection) {
            'courses' => 'My courses',
            'grades' => 'Recent grades',
            'join' => 'Join a course',
            default => abort(404),
        };
        $classrooms = $portalSection === 'courses'
            ? Classroom::whereHas('enrollments', fn ($query) => $query->where('student_id', $user->id)->where('status', 'active'))
                ->with('teacher')->get()
            : collect();

        if ($portalSection !== 'grades') {
            return view('student.dashboard', compact('classrooms', 'user', 'portalSection', 'pageTitle'));
        }

        $publishedAssessments = Assessment::whereNull('quarter_gradebook_id')
            ->where('status', 'published')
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

        return view('student.dashboard', compact('grades', 'classrooms', 'user', 'portalSection', 'pageTitle'));
    }
}
