<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Quarter;
use App\Models\QuarterGradebook;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuarterController extends Controller
{
    public function index()
    {
        return view('admin.quarters.index', [
            'quarters' => Quarter::with('semester.schoolYear')->latest()->get(),
        ]);
    }

    public function create()
    {
        return view('admin.quarters.create', [
            'semesters' => Semester::with('schoolYear')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'semester_id' => 'required|integer|exists:semesters,id',
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('quarters', 'name')->where('semester_id', $request->input('semester_id')),
            ],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        Quarter::create($data);

        return redirect()->route('admin.quarters.index')
            ->with('success', 'Quarter created.');
    }

    public function edit(Quarter $quarter)
    {
        return view('admin.quarters.edit', [
            'quarter' => $quarter,
            'semesters' => Semester::with('schoolYear')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Quarter $quarter)
    {
        $data = $request->validate([
            'semester_id' => 'required|integer|exists:semesters,id',
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('quarters', 'name')
                    ->where('semester_id', $request->input('semester_id'))
                    ->ignore($quarter->id),
            ],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'sometimes|boolean',
        ]);

        if ((int) $data['semester_id'] !== (int) $quarter->semester_id
            && QuarterGradebook::where('quarter_id', $quarter->id)->exists()) {
            throw ValidationException::withMessages([
                'semester_id' => 'Cannot move this quarter to a different semester because quarter gradebooks already exist.',
            ]);
        }

        $quarter->update($data);

        return redirect()->route('admin.quarters.index')
            ->with('success', 'Quarter updated.');
    }
}
