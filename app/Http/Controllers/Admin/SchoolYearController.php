<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use Illuminate\Http\Request;

class SchoolYearController extends Controller
{
    public function index()
    {
        return view('admin.school_years.index', [
            'schoolYears' => SchoolYear::withCount(['semesters', 'sections'])->latest()->get(),
        ]);
    }

    public function create()
    {
        return view('admin.school_years.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:school_years,name',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        SchoolYear::create($data);

        return redirect()->route('admin.school-years.index')
            ->with('success', 'School year created.');
    }

    public function edit(SchoolYear $schoolYear)
    {
        return view('admin.school_years.edit', compact('schoolYear'));
    }

    public function update(Request $request, SchoolYear $schoolYear)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:school_years,name,' . $schoolYear->id,
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'sometimes|boolean',
        ]);

        $schoolYear->update($data);

        return redirect()->route('admin.school-years.index')
            ->with('success', 'School year updated.');
    }
}
