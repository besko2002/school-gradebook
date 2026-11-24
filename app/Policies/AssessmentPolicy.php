<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AssessmentPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $authUser): bool
    {
        return $authUser->role === 'teacher';
    }

    public function view(User $authUser, Assessment $assessment): bool
    {
        // Authorization follows the current class assignment, not the author.
        if ($authUser->role === 'teacher' && $authUser->id === $assessment->classroom->teacher_id) {
            return true;
        }

        if ($authUser->role === 'student' && $assessment->status === 'published') {
            return $assessment->classroom->enrollments()
                ->where('student_id', $authUser->id)->where('status', 'active')->exists()
                && $assessment->grades()->where('student_id', $authUser->id)->exists();
        }

        return false;
    }

    public function create(User $authUser): bool
    {
        return $authUser->role === 'teacher';
    }

    public function update(User $authUser, Assessment $assessment): bool
    {
        return $authUser->role === 'teacher' && $authUser->id === $assessment->classroom->teacher_id;
    }

    public function delete(User $authUser, Assessment $assessment): bool
    {
        return $authUser->role === 'teacher' && $authUser->id === $assessment->classroom->teacher_id;
    }

    public function publish(User $authUser, Assessment $assessment): bool
    {
        return $authUser->role === 'teacher' && $authUser->id === $assessment->classroom->teacher_id;
    }

    public function saveGrades(User $authUser, Assessment $assessment): bool
    {
        return $authUser->role === 'teacher' && $authUser->id === $assessment->classroom->teacher_id;
    }
}
