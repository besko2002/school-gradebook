<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\User;

class ClassAccess
{
    public static function teacher(User $user, Classroom $classroom): void
    {
        abort_unless($user->role === 'teacher' && $classroom->teacher_id === $user->id, 403);
    }

    public static function student(User $user, Classroom $classroom): void
    {
        abort_unless($user->role === 'student' && $classroom->enrollments()
            ->where('student_id', $user->id)->where('status', 'active')->exists(), 403);
    }
}
