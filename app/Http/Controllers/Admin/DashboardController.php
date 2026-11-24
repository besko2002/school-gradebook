<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Semester;
use App\Models\User;

class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', [
            'counts' => [
                'schoolYears' => SchoolYear::count(),
                'semesters' => Semester::count(),
                'quarters' => Quarter::count(),
                'sections' => Section::count(),
                'teachers' => User::where('role', 'teacher')->count(),
                'students' => User::where('role', 'student')->count(),
                'classes' => Classroom::count(),
                'assessments' => Assessment::count(),
            ],
            'pendingActivations' => User::where('is_active', false)
                ->whereIn('role', ['teacher', 'student'])
                ->latest()
                ->limit(8)
                ->get(),
            'classes' => Classroom::with('teacher')
                ->withCount(['enrollments' => fn ($query) => $query->where('status', 'active')])
                ->latest()
                ->limit(8)
                ->get(),
        ]);
    }
}
