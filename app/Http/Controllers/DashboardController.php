<?php

namespace App\Http\Controllers;

use App\Actions\DetectAtRiskStudents;
use App\Models\Assessment;
use App\Models\Classroom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function home(): RedirectResponse
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        return match (auth()->user()->role) {
            'admin' => redirect()->route('admin.dashboard'),
            'teacher' => redirect()->route('teacher.dashboard'),
            default => redirect()->route('student.results'),
        };
    }

    public function teacher(Request $request, DetectAtRiskStudents $atRiskDetector)
    {
        $user = $request->user();
        $portalSection = $request->query('view', 'courses');
        $pageTitle = match ($portalSection) {
            'courses' => 'Teaching dashboard',
            'drafts' => 'Draft assessments',
            'create' => 'Create a course',
            default => abort(404),
        };

        $classrooms = $portalSection === 'courses'
            ? Classroom::where('teacher_id', $user->id)->get()
            : collect();
        $drafts = $portalSection === 'drafts'
            ? Assessment::where('status', 'draft')
                ->whereHas('classroom', fn ($query) => $query->where('teacher_id', $user->id))
                ->with('classroom')->get()
            : collect();

        $atRisk = $portalSection === 'courses'
            ? $atRiskDetector->forTeacher($user)
            : ['summary' => ['total' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'flagged' => 0], 'alerts' => []];

        return view('teacher.dashboard', [
            'classrooms' => $classrooms,
            'drafts' => $drafts,
            'user' => $user,
            'portalSection' => $portalSection,
            'pageTitle' => $pageTitle,
            'atRiskSummary' => $atRisk['summary'],
            'atRiskAlerts' => array_slice($atRisk['alerts'], 0, 10),
        ]);
    }
}
