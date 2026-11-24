<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class UserPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $authUser): bool
    {
        return false;
    }

    public function view(User $authUser, User $user): bool
    {
        return $authUser->id === $user->id;
    }

    public function update(User $authUser, User $user): bool
    {
        return $authUser->id === $user->id;
    }

    public function manageClasses(User $authUser): bool
    {
        return $authUser->role === 'teacher' || $authUser->role === 'admin';
    }

    public function manageSchoolYear(User $authUser): bool
    {
        return $authUser->role === 'admin';
    }

    public function manageSemester(User $authUser): bool
    {
        return $authUser->role === 'admin';
    }

    public function manageQuarter(User $authUser): bool
    {
        return $authUser->role === 'admin';
    }

    public function manageSection(User $authUser): bool
    {
        return $authUser->role === 'admin';
    }

    public function createAccount(User $authUser): bool
    {
        return $authUser->role === 'admin';
    }

    public function impersonateStudent(User $authUser): bool
    {
        return $authUser->role === 'admin';
    }
}
