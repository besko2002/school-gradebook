<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Quarter;
use App\Models\Semester;
use Illuminate\Http\Request;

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
            'semester_id' => 'required|exists:semesters,id',
            'name' => 'required|string|max:255',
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
            'semester_id' => 'required|exists:semesters,id',
            'name' => 'required|string|max:255',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_active' => 'sometimes|boolean',
        ]);

        $quarter->update($data);

        return redirect()->route('admin.quarters.index')
            ->with('success', 'Quarter updated.');
    }
}
