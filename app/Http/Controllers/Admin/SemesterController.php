<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SemesterController extends Controller
{
    public function index()
    {
        return view('admin.semesters.index', [
            'semesters' => Semester::with('schoolYear')->withCount('quarters')->latest()->get(),
        ]);
    }

    public function create()
    {
        return view('admin.semesters.create', [
            'schoolYears' => SchoolYear::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'school_year_id' => 'required|integer|exists:school_years,id',
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('semesters', 'name')->where('school_year_id', $request->input('school_year_id')),
            ],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        Semester::create($data);

        return redirect()->route('admin.semesters.index')
            ->with('success', 'Semester created.');
    }

    public function edit(Semester $semester)
    {
        return view('admin.semesters.edit', [
            'semester' => $semester,
            'schoolYears' => SchoolYear::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Semester $semester)
    {
        $data = $request->validate([
            'school_year_id' => 'required|integer|exists:school_years,id',
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('semesters', 'name')
                    ->where('school_year_id', $request->input('school_year_id'))
                    ->ignore($semester->id),
            ],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'sometimes|boolean',
        ]);

        $semester->update($data);

        return redirect()->route('admin.semesters.index')
            ->with('success', 'Semester updated.');
    }
}
