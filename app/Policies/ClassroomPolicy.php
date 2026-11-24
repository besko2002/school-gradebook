<?php

namespace App\Policies;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClassroomPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $authUser): bool
    {
        return $authUser->role === 'teacher';
    }

    public function view(User $authUser, Classroom $classroom): bool
    {
        if ($authUser->role === 'teacher' && $authUser->id === $classroom->teacher_id) {
            return true;
        }

        if ($authUser->role === 'student') {
            return $classroom->enrollments()->where('student_id', $authUser->id)->where('status', 'active')->exists();
        }

        return false;
    }

    public function create(User $authUser): bool
    {
        return $authUser->role === 'teacher';
    }

    public function update(User $authUser, Classroom $classroom): bool
    {
        return $authUser->role === 'teacher' && $authUser->id === $classroom->teacher_id;
    }

    public function delete(User $authUser, Classroom $classroom): bool
    {
        return $authUser->role === 'teacher' && $authUser->id === $classroom->teacher_id;
    }

    public function manageAssessments(User $authUser, Classroom $classroom): bool
    {
        return $authUser->role === 'teacher' && $authUser->id === $classroom->teacher_id;
    }
}
