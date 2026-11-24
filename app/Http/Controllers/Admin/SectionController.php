<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Semester;
use Illuminate\Http\Request;

class SectionController extends Controller
{
    public function index()
    {
        return view('admin.sections.index', [
            'sections' => Section::with(['schoolYear', 'semester', 'quarter'])
                ->withCount('classrooms')
                ->latest()
                ->get(),
        ]);
    }

    public function create()
    {
        return view('admin.sections.create', $this->formOptions());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'program_level' => 'nullable|string|max:255',
            'school_year_id' => 'nullable|exists:school_years,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'quarter_id' => 'nullable|exists:quarters,id',
        ]);

        Section::create($data);

        return redirect()->route('admin.sections.index')
            ->with('success', 'Section created.');
    }

    public function edit(Section $section)
    {
        return view('admin.sections.edit', [
            'section' => $section,
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, Section $section)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'program_level' => 'nullable|string|max:255',
            'school_year_id' => 'nullable|exists:school_years,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'quarter_id' => 'nullable|exists:quarters,id',
            'is_active' => 'sometimes|boolean',
        ]);

        $section->update($data);

        return redirect()->route('admin.sections.index')
            ->with('success', 'Section updated.');
    }

    private function formOptions(): array
    {
        return [
            'schoolYears' => SchoolYear::orderBy('name')->get(),
            'semesters' => Semester::with('schoolYear')->orderBy('name')->get(),
            'quarters' => Quarter::with('semester')->orderBy('name')->get(),
        ];
    }
}
