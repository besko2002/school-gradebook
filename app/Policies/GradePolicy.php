<?php

namespace App\Policies;

use App\Models\Grade;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class GradePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $authUser): bool
    {
        return $authUser->role === 'teacher';
    }

    public function view(User $authUser, Grade $grade): bool
    {
        return ($authUser->role === 'teacher' && $grade->assessment->classroom->teacher_id === $authUser->id)
            || ($authUser->role === 'student' && $grade->student_id === $authUser->id && $grade->assessment->status === 'published');
    }

    public function update(User $authUser, Grade $grade): bool
    {
        // The currently assigned teacher can modify scores until publication.
        return $authUser->role === 'teacher'
            && $authUser->id === $grade->assessment->classroom->teacher_id
            && $grade->canBeModified();
    }

    public function delete(User $authUser, Grade $grade): bool
    {
        return $authUser->role === 'teacher'
            && $authUser->id === $grade->assessment->classroom->teacher_id;
    }
}
