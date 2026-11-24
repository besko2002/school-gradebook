<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateClassroomRequest;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class ClassroomController extends Controller
{
    public function index(): JsonResponse
    {
        $user = auth()->user();
        $courses = Classroom::query();

        if ($user->role === 'student') {
            $courses->whereHas('enrollments', fn ($query) => $query
                ->where('student_id', $user->id)->where('status', 'active'));
        } elseif ($user->role === 'teacher') {
            $courses->where('teacher_id', $user->id);
        } else {
            abort(403);
        }

        return response()->json($courses->with($this->visibleRelations($user))->get());
    }

    public function store(CreateClassroomRequest $request): JsonResponse
    {
        $classroom = Classroom::create([
            ...$request->validated(),
            'teacher_id' => $request->user()->id,
        ]);

        return response()->json($classroom, 201)->withHeaders([
            'Location' => route('classrooms.show', $classroom),
        ]);
    }

    public function show(Classroom $classroom): JsonResponse
    {
        $this->authorize('view', $classroom);

        return response()->json($classroom->load($this->visibleRelations(auth()->user())));
    }

    private function visibleRelations(User $user): array
    {
        if ($user->role === 'student') {
            return [
                'teacher:id,name',
                'enrollments' => fn ($query) => $query
                    ->where('student_id', $user->id)->where('status', 'active'),
                'assessments' => fn ($query) => $query
                    ->where('status', 'published')
                    ->whereHas('grades', fn ($grades) => $grades->where('student_id', $user->id)),
            ];
        }

        return ['teacher', 'enrollments.student', 'assessments'];
    }
}
