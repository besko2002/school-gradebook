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
        ]);

        $classroom = Classroom::create([
            'name' => $data['name'],
            'code' => $data['code'] ?? Str::upper(Str::random(8)),
            'semester' => Semester::findOrFail($data['semester_id'])->name,
            'semester_id' => $data['semester_id'],
            'section_id' => $data['section_id'] ?? null,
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

        return view('admin.classes.show', [
            'classroom' => $classroom,
            'teachers' => User::where('role', 'teacher')->orderBy('name')->get(),
            'availableStudents' => User::where('role', 'student')
                ->whereNotIn('id', $classroom->enrollments->pluck('student_id'))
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

        $classroom->update(['teacher_id' => $data['teacher_id']]);

        return back()->with('success', 'Teacher assignment updated.');
    }

    public function assignSemester(Request $request, Classroom $classroom)
    {
        $data = $request->validate([
            'semester_id' => 'required|integer|exists:semesters,id',
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('semester_id', $request->input('semester_id'))],
        ]);
        $classroom->update([
            'semester_id' => $data['semester_id'],
            'semester' => Semester::findOrFail($data['semester_id'])->name,
            'section_id' => $data['section_id'] ?? null,
        ]);
        return back()->with('success', 'Semester and section updated.');
    }

    public function enrollStudent(Request $request, Classroom $classroom)
    {
        $data = $request->validate([
            'student_id' => 'required|exists:users,id,role,student',
        ]);

        Enrollment::firstOrCreate(
            ['class_id' => $classroom->id, 'student_id' => $data['student_id']],
            ['status' => 'active'],
        );

        return back()->with('success', 'Student enrolled in this class.');
    }
}
