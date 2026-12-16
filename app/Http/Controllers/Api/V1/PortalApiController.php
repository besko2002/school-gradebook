<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\AcademicStanding;
use App\Actions\BuildStudentTranscript;
use App\Actions\DetectAtRiskStudents;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\User;
use App\Support\AttendanceSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalApiController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $payload = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'student_number' => $user->student_number,
            'is_active' => $user->is_active,
        ];

        if ($user->role === 'student') {
            $payload['academic_standing'] = AcademicStanding::forStudent($user);
        }

        return response()->json(['data' => $payload]);
    }

    public function classes(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Classroom::query()
            ->with(['teacher:id,name,email', 'academicSemester:id,name'])
            ->withCount(['enrollments as active_students_count' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('name');

        if ($user->role === 'teacher') {
            $query->where('teacher_id', $user->id);
        } elseif ($user->role === 'student') {
            $query->whereHas('enrollments', fn ($q) => $q->where('student_id', $user->id)->where('status', 'active'));
        } elseif ($user->role !== 'admin') {
            abort(403);
        }

        $classes = $query->get()->map(fn (Classroom $classroom) => [
            'id' => $classroom->id,
            'name' => $classroom->name,
            'code' => $classroom->code,
            'semester' => $classroom->semester,
            'semester_id' => $classroom->semester_id,
            'credit_hours' => $classroom->credit_hours !== null ? bcadd((string) $classroom->credit_hours, '0', 2) : '1.00',
            'active_students_count' => $classroom->active_students_count,
            'teacher' => $classroom->teacher ? [
                'id' => $classroom->teacher->id,
                'name' => $classroom->teacher->name,
            ] : null,
        ]);

        return response()->json(['data' => $classes]);
    }

    public function attendance(Request $request, Classroom $classroom): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'student') {
            $enrolled = $classroom->enrollments()
                ->where('student_id', $user->id)
                ->where('status', 'active')
                ->exists();
            abort_unless($enrolled, 403);

            $summary = AttendanceSummary::forStudent($user->id, $classroom->id);
            $records = AttendanceRecord::where('student_id', $user->id)
                ->whereHas('session', fn ($q) => $q->where('class_id', $classroom->id))
                ->with('session:id,class_id,session_date,topic')
                ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
                ->orderByDesc('attendance_sessions.session_date')
                ->select('attendance_records.*')
                ->get()
                ->map(fn (AttendanceRecord $record) => [
                    'session_date' => $record->session?->session_date?->toDateString(),
                    'topic' => $record->session?->topic,
                    'status' => $record->status,
                    'notes' => $record->notes,
                ]);

            return response()->json([
                'data' => [
                    'class_id' => $classroom->id,
                    'class_name' => $classroom->name,
                    'summary' => $summary,
                    'records' => $records,
                ],
            ]);
        }

        abort_unless($user->role === 'admin' || ($user->role === 'teacher' && $classroom->teacher_id === $user->id), 403);

        $enrollments = $classroom->enrollments()
            ->where('status', 'active')
            ->with('student:id,name,student_number')
            ->orderBy('student_id')
            ->get();

        $studentIds = $enrollments->pluck('student_id')->all();
        $summaries = AttendanceSummary::forClassroomStudents($classroom->id, $studentIds);

        $sessions = AttendanceSession::where('class_id', $classroom->id)
            ->with(['records:id,attendance_session_id,student_id,status,notes'])
            ->orderByDesc('session_date')
            ->limit(30)
            ->get()
            ->map(fn (AttendanceSession $session) => [
                'id' => $session->id,
                'session_date' => $session->session_date->toDateString(),
                'topic' => $session->topic,
                'records' => $session->records->map(fn (AttendanceRecord $r) => [
                    'student_id' => $r->student_id,
                    'status' => $r->status,
                    'notes' => $r->notes,
                ])->values(),
            ]);

        return response()->json([
            'data' => [
                'class_id' => $classroom->id,
                'class_name' => $classroom->name,
                'students' => $enrollments->map(fn ($enrollment) => [
                    'student_id' => $enrollment->student_id,
                    'name' => $enrollment->student?->name,
                    'student_number' => $enrollment->student?->student_number,
                    'summary' => $summaries[$enrollment->student_id] ?? AttendanceSummary::fromCounts(0, 0, 0, 0, 0),
                ])->values(),
                'sessions' => $sessions,
            ],
        ]);
    }

    public function atRisk(Request $request, Classroom $classroom, DetectAtRiskStudents $detector): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'admin' || ($user->role === 'teacher' && $classroom->teacher_id === $user->id), 403);

        $result = $detector->forClassroom($classroom);

        return response()->json([
            'data' => [
                'class_id' => $classroom->id,
                'class_name' => $classroom->name,
                'summary' => $result['summary'],
                'students' => $result['students'],
            ],
        ]);
    }

    public function transcript(Request $request, Semester $semester, BuildStudentTranscript $builder): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'student') {
            $targetStudent = $user;
        } elseif ($user->role === 'admin') {
            $data = $request->validate([
                'student_id' => 'required|integer|exists:users,id,role,student',
            ]);
            $targetStudent = User::findOrFail($data['student_id']);
        } else {
            abort(403, 'Transcript access is restricted to the student or an administrator.');
        }

        $transcript = $builder->forSemester($targetStudent, $semester);
        if ($transcript === null) {
            return response()->json(['message' => 'No published semester results found for this term.'], 404);
        }

        return response()->json(['data' => $transcript]);
    }
}
