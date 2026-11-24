<?php

namespace App\Http\Controllers\Admin;

use App\Actions\IssueActivationLink;
use App\Actions\ProvisionAccount;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function teachers()
    {
        return view('admin.teachers', [
            'users' => User::where('role', 'teacher')->latest()->get(),
        ]);
    }

    public function storeTeacher(Request $request, ProvisionAccount $provisionAccount)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
        ]);

        ['user' => $user, 'token' => $token] = $provisionAccount->execute(
            $data['name'],
            $data['email'],
            'teacher',
        );

        return redirect()->route('admin.teachers')
            ->with('success', "Teacher account created for {$user->name}. Share the one-time activation link below.")
            ->with('activation_url', route('activate.show', $token))
            ->with('activation_name', $user->name);
    }

    public function students()
    {
        return view('admin.students', [
            'users' => User::where('role', 'student')->latest()->get(),
        ]);
    }

    public function storeStudent(Request $request, ProvisionAccount $provisionAccount)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'student_number' => 'required|string|max:255|unique:users,student_number',
        ]);

        ['user' => $user, 'token' => $token] = $provisionAccount->execute(
            $data['name'],
            $data['email'],
            'student',
            $data['student_number'],
        );

        return redirect()->route('admin.students')
            ->with('success', "Student account created for {$user->name}. Share the one-time activation link below.")
            ->with('activation_url', route('activate.show', $token))
            ->with('activation_name', $user->name);
    }

    /**
     * Issue a replacement activation link. The previous link stops working.
     */
    public function regenerateActivation(Request $request, User $user, IssueActivationLink $issueActivationLink)
    {
        abort_unless(in_array($user->role, ['teacher', 'student'], true), 404);

        if ($user->is_active) {
            return back()->with('error', 'This account is already active. No activation link is needed.');
        }

        $token = $issueActivationLink->execute($user);

        return back()
            ->with('success', "A new one-time activation link was generated for {$user->name}.")
            ->with('activation_url', route('activate.show', $token))
            ->with('activation_name', $user->name);
    }
}
