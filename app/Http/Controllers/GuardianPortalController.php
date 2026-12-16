<?php

namespace App\Http\Controllers;

use App\Actions\BuildStudentTranscript;
use App\Actions\GuardianAccess;
use App\Models\{GuardianStudentLink, Semester, SemesterPublication, User};
use App\Support\AttendanceSummary;
use App\Support\PublishedResults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class GuardianPortalController extends Controller
{
    public function access(string $token, GuardianAccess $access)
    {
        if (!$access->available($token)) return response()->view('guardian.unavailable', [], 404);
        return view('guardian.access', compact('token'));
    }

    public function redeem(Request $request, string $token, GuardianAccess $access)
    {
        [$raw, $session] = $access->redeem($token);
        $minutes = max(1, (int) ceil(now()->diffInSeconds($session->expires_at, false) / 60));
        $cookie = Cookie::make(GuardianAccess::COOKIE, $raw, $minutes, '/guardian', null,
            config('session.secure') ?? $request->isSecure(), true, false, 'lax');
        return redirect()->route('guardian.index')->withCookie($cookie);
    }

    private function students(Request $request)
    {
        $guardian = $request->attributes->get('guardian_profile');
        return User::where('role', 'student')->whereIn('id', $guardian->links()->whereNull('revoked_at')->select('student_id'))
            ->orderBy('name')->get(['id', 'name', 'student_number']);
    }

    private function requireStudent(Request $request, int $studentId): void
    {
        $guardian = $request->attributes->get('guardian_profile');
        abort_unless(GuardianStudentLink::where('guardian_id', $guardian->id)
            ->where('student_id', $studentId)->whereNull('revoked_at')
            ->whereHas('student', fn ($q) => $q->where('role', 'student'))->exists(), 403, 'This student is not actively linked to your guardian profile.');
    }

    public function index(Request $request, BuildStudentTranscript $transcripts)
    {
        $students = $this->students($request);
        $studentId = $request->validate(['student_id' => 'nullable|integer|min:1'])['student_id'] ?? $students->first()?->id;
        if ($studentId) $this->requireStudent($request, (int) $studentId);
        $selected = $students->firstWhere('id', (int) $studentId);
        $reports = $selected ? SemesterPublication::whereRaw('jsonb_exists(snapshot->\'results\', ?)', [(string) $selected->id])
            ->orderByDesc('published_at')->get() : collect();
        $attendanceSummary = $selected ? AttendanceSummary::forStudent($selected->id) : null;
        $transcriptSemesters = $selected ? $transcripts->availableSemesters($selected) : collect();

        return view('guardian.index', compact('students', 'selected', 'reports', 'attendanceSummary', 'transcriptSemesters'));
    }

    public function report(Request $request, User $student, SemesterPublication $publication)
    {
        // Do not trust the selector, previous request, URL or a published roster alone.
        $this->requireStudent($request, $student->id);
        $snapshot = PublishedResults::semesterSnapshot($publication);
        abort_unless(isset($snapshot['results'][(string) $student->id]), 404);
        $results = [$snapshot['results'][(string) $student->id]];
        $students = $this->students($request);
        $selected = $students->firstWhere('id', $student->id);
        return view('guardian.report', compact('publication', 'snapshot', 'results', 'students', 'selected'));
    }

    public function transcript(Request $request, User $student, Semester $semester, BuildStudentTranscript $builder)
    {
        $this->requireStudent($request, $student->id);
        $transcript = $builder->forSemester($student, $semester);
        abort_unless($transcript !== null, 404);

        $students = $this->students($request);
        $selected = $students->firstWhere('id', $student->id);

        return view('transcripts.guardian', compact('transcript', 'semester', 'students', 'selected'));
    }

    public function logout(Request $request)
    {
        $request->attributes->get('guardian_session')->delete();
        return response()->view('guardian.signed-out')->withCookie(Cookie::forget(GuardianAccess::COOKIE, '/guardian'));
    }
}
