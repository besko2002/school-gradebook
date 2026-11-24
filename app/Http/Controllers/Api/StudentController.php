<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use Illuminate\Http\JsonResponse;

class StudentController extends Controller
{
    public function results(): JsonResponse
    {
        $user = auth()->user();

        abort_unless($user->role === 'student', 403);
        $this->authorize('view', $user);

        $grades = Grade::where('student_id', $user->id)
            ->whereHas('assessment', fn ($query) => $query
                ->where('status', 'published')
                // Only grades from classes the student is actively enrolled in.
                ->whereHas('classroom.enrollments', fn ($enrollments) => $enrollments
                    ->where('student_id', $user->id)
                    ->where('status', 'active')))
            ->with('assessment')
            ->get()
            ->map(fn (Grade $grade) => [
                'assessment_id' => $grade->assessment_id,
                'title' => $grade->assessment->title,
                'max_score' => $grade->assessment->max_score,
                'score' => $grade->score,
                'published_at' => $grade->assessment->published_at,
            ]);

        return response()->json(['grades' => $grades]);
    }
}
