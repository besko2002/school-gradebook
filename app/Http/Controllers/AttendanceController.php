<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Support\AttendanceSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    public function index(Request $request, Classroom $classroom)
    {
        $this->authorize('update', $classroom);

        $selectedDate = $request->query('date');
        if (!is_string($selectedDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectedDate = now()->toDateString();
        }

        $activeEnrollments = $classroom->enrollments()
            ->where('status', 'active')
            ->with('student')
            ->orderBy('student_id')
            ->get()
            ->sortBy(fn ($enrollment) => $enrollment->student?->name)
            ->values();

        $studentIds = $activeEnrollments->pluck('student_id')->all();
        $summaries = AttendanceSummary::forClassroomStudents($classroom->id, $studentIds);

        $sessions = AttendanceSession::where('class_id', $classroom->id)
            ->with(['records.student', 'recorder:id,name'])
            ->orderByDesc('session_date')
            ->limit(30)
            ->get();

        $currentSession = AttendanceSession::where('class_id', $classroom->id)
            ->whereDate('session_date', $selectedDate)
            ->with('records')
            ->first();

        $existingByStudent = $currentSession
            ? $currentSession->records->keyBy('student_id')
            : collect();

        return view('attendance.teacher', [
            'classroom' => $classroom,
            'selectedDate' => $selectedDate,
            'currentSession' => $currentSession,
            'activeEnrollments' => $activeEnrollments,
            'existingByStudent' => $existingByStudent,
            'summaries' => $summaries,
            'sessions' => $sessions,
        ]);
    }

    public function store(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('update', $classroom);

        $data = $request->validate([
            'session_date' => 'required|date',
            'topic' => 'nullable|string|max:255',
            'records' => 'required|array|min:1',
            'records.*.student_id' => 'required|integer|distinct',
            'records.*.status' => ['required', Rule::in(array_keys(AttendanceRecord::STATUSES))],
            'records.*.notes' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($request, $classroom, $data) {
            $locked = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->teacher_id === $request->user()->id, 403);

            $activeStudentIds = $locked->enrollments()
                ->where('status', 'active')
                ->pluck('student_id')
                ->all();

            foreach ($data['records'] as $entry) {
                abort_unless(
                    in_array((int) $entry['student_id'], $activeStudentIds, true),
                    422,
                    'Only actively enrolled students can be marked for attendance in this class.',
                );
            }

            $session = AttendanceSession::updateOrCreate(
                [
                    'class_id' => $locked->id,
                    'session_date' => $data['session_date'],
                ],
                [
                    'topic' => $data['topic'] ?? null,
                    'recorded_by' => $request->user()->id,
                ],
            );

            foreach ($data['records'] as $entry) {
                AttendanceRecord::updateOrCreate(
                    [
                        'attendance_session_id' => $session->id,
                        'student_id' => (int) $entry['student_id'],
                    ],
                    [
                        'status' => $entry['status'],
                        'notes' => isset($entry['notes']) && trim((string) $entry['notes']) !== ''
                            ? trim((string) $entry['notes'])
                            : null,
                    ],
                );
            }
        });

        return redirect()->route('attendance.index', ['classroom' => $classroom, 'date' => $data['session_date']])
            ->with('success', "Attendance saved for {$data['session_date']}.");
    }

    public function studentIndex(Request $request)
    {
        $student = $request->user();
        $overall = AttendanceSummary::forStudent($student->id);

        $enrolledClasses = Classroom::whereHas('enrollments', fn ($q) => $q
            ->where('student_id', $student->id)
            ->where('status', 'active'))
            ->with('teacher:id,name')
            ->orderBy('name')
            ->get();

        $classSummaries = $enrolledClasses->map(fn (Classroom $classroom) => [
            'classroom' => $classroom,
            'summary' => AttendanceSummary::forStudent($student->id, $classroom->id),
        ]);

        $records = AttendanceRecord::where('student_id', $student->id)
            ->with(['session.classroom:id,name,code'])
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->orderByDesc('attendance_sessions.session_date')
            ->select('attendance_records.*')
            ->limit(60)
            ->get();

        return view('attendance.student', [
            'classroom' => null,
            'overall' => $overall,
            'classSummaries' => $classSummaries,
            'records' => $records,
        ]);
    }

    public function studentClass(Request $request, Classroom $classroom)
    {
        $this->authorize('view', $classroom);
        $student = $request->user();

        $overall = AttendanceSummary::forStudent($student->id, $classroom->id);
        $records = AttendanceRecord::where('student_id', $student->id)
            ->whereHas('session', fn ($q) => $q->where('class_id', $classroom->id))
            ->with(['session.classroom:id,name,code'])
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->orderByDesc('attendance_sessions.session_date')
            ->select('attendance_records.*')
            ->get();

        return view('attendance.student', [
            'classroom' => $classroom->load('teacher:id,name'),
            'overall' => $overall,
            'classSummaries' => collect(),
            'records' => $records,
        ]);
    }
}
