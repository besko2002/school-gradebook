<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\QuarterPublication;
use App\Models\Section;
use App\Models\Semester;
use App\Models\SemesterPublication;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ClassroomController extends Controller
{
    public function index()
    {
        return view('admin.classes.index', [
            'classes' => Classroom::with(['teacher', 'section'])
                ->withCount(['enrollments' => fn ($query) => $query->where('status', 'active')])
                ->latest()
                ->get(),
            'semesters' => Semester::with('schoolYear')->orderBy('name')->get(),
            'sections' => Section::with(['schoolYear', 'semester'])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        // Compatibility for old clients: only an unambiguous label can resolve to an ID.
        if (!$request->filled('semester_id') && $request->filled('semester')) {
            $matches = Semester::where('name', $request->input('semester'))->pluck('id');
            if ($matches->count() === 1) {
                $request->merge(['semester_id' => $matches->first()]);
            }
        }
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:64|unique:classes,code',
            'semester_id' => 'required|integer|exists:semesters,id',
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('semester_id', $request->input('semester_id'))],
            'credit_hours' => 'nullable|numeric|min:0.25|max:20',
        ]);

        $classroom = Classroom::create([
            'name' => $data['name'],
            'code' => $data['code'] ?? Str::upper(Str::random(8)),
            'semester' => Semester::findOrFail($data['semester_id'])->name,
            'semester_id' => $data['semester_id'],
            'section_id' => $data['section_id'] ?? null,
            'credit_hours' => $data['credit_hours'] ?? 1.00,
        ]);

        return redirect()->route('admin.classes.show', $classroom)
            ->with('success', "Class '{$classroom->name}' created. Assign a teacher and enroll students.");
    }

    public function show(Classroom $classroom)
    {
        $classroom->load([
            'teacher',
            'section.schoolYear',
            'section.semester',
            'section.quarter',
            'enrollments.student',
        ]);

        $activeStudentIds = $classroom->enrollments
            ->where('status', 'active')
            ->pluck('student_id');

        return view('admin.classes.show', [
            'classroom' => $classroom,
            'teachers' => User::where('role', 'teacher')->orderBy('name')->get(),
            'availableStudents' => User::where('role', 'student')
                ->whereNotIn('id', $activeStudentIds)
                ->orderBy('name')
                ->get(),
            'activeEnrollments' => $classroom->enrollments
                ->where('status', 'active')
                ->sortBy(fn ($enrollment) => $enrollment->student?->name)
                ->values(),
            'destinationClasses' => Classroom::whereKeyNot($classroom->id)
                ->with('academicSemester')
                ->orderBy('name')
                ->get(),
            'publishedQuarters' => QuarterPublication::whereHas('gradebook', fn ($query) => $query->where('class_id', $classroom->id))
                ->with(['gradebook.quarter'])
                ->latest('published_at')
                ->get(),
            'publishedSemesters' => SemesterPublication::where('class_id', $classroom->id)
                ->latest('published_at')
                ->get(),
            'sections' => Section::orderBy('name')->get(),
            'semesters' => Semester::with('schoolYear')->orderBy('name')->get(),
        ]);
    }

    public function assignTeacher(Request $request, Classroom $classroom)
    {
        $data = $request->validate([
            'teacher_id' => 'required|exists:users,id,role,teacher',
        ]);

        // Acquire the class row lock first to serialize with quarter/assessment operations.
        DB::transaction(function () use ($classroom, $data) {
            $locked = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            $locked->update(['teacher_id' => $data['teacher_id']]);
        });

        return back()->with('success', 'Teacher assignment updated.');
    }

    public function assignSemester(Request $request, Classroom $classroom)
    {
        $data = $request->validate([
            'semester_id' => 'required|integer|exists:semesters,id',
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('semester_id', $request->input('semester_id'))],
        ]);

        // Acquire the class row lock first to prevent semester races against open/publish flows.
        DB::transaction(function () use ($classroom, $data) {
            $locked = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            $semester = Semester::findOrFail($data['semester_id']);
            $locked->update([
                'semester_id' => $semester->id,
                'semester' => $semester->name,
                'section_id' => $data['section_id'] ?? null,
            ]);
        });

        return back()->with('success', 'Semester and section updated.');
    }

    public function enrollStudent(Request $request, Classroom $classroom)
    {
        $data = $request->validate([
            'student_id' => 'required|exists:users,id,role,student',
        ]);

        DB::transaction(function () use ($classroom, $data) {
            $locked = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            $enrollment = Enrollment::where('class_id', $locked->id)
                ->where('student_id', $data['student_id'])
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
                    'class_id' => $locked->id,
                    'student_id' => $data['student_id'],
                    'status' => 'active',
                ]);
            }
        });

        return back()->with('success', 'Student enrolled in this class.');
    }
}
