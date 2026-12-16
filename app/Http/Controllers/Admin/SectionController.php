<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        $data = $this->validateSection($request);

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
        $data = $this->validateSection($request, true);

        $section->update($data);

        return redirect()->route('admin.sections.index')
            ->with('success', 'Section updated.');
    }

    private function validateSection(Request $request, bool $includeActive = false): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'program_level' => 'nullable|string|max:255',
            'school_year_id' => 'nullable|integer|exists:school_years,id',
            'semester_id' => 'nullable|integer|exists:semesters,id',
            'quarter_id' => 'nullable|integer|exists:quarters,id',
        ];
        if ($includeActive) {
            $rules['is_active'] = 'sometimes|boolean';
        }

        $data = $request->validate($rules);

        $schoolYearId = $data['school_year_id'] ?? null;
        $semesterId = $data['semester_id'] ?? null;
        $quarterId = $data['quarter_id'] ?? null;

        if ($semesterId !== null && $schoolYearId !== null) {
            $semester = Semester::find($semesterId);
            if (!$semester || (int) $semester->school_year_id !== (int) $schoolYearId) {
                throw ValidationException::withMessages([
                    'semester_id' => 'The selected semester must belong to the chosen school year.',
                ]);
            }
        }

        if ($quarterId !== null) {
            $quarter = Quarter::with('semester')->find($quarterId);
            if ($semesterId !== null && (!$quarter || (int) $quarter->semester_id !== (int) $semesterId)) {
                throw ValidationException::withMessages([
                    'quarter_id' => 'The selected quarter must belong to the chosen semester.',
                ]);
            }
            if ($schoolYearId !== null && (!$quarter?->semester || (int) $quarter->semester->school_year_id !== (int) $schoolYearId)) {
                throw ValidationException::withMessages([
                    'quarter_id' => 'The selected quarter must belong to the chosen school year.',
                ]);
            }
        }

        return $data;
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
