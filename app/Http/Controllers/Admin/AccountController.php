<?php

namespace App\Http\Controllers\Admin;

use App\Actions\IssueActivationLink;
use App\Actions\ProvisionAccount;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AccountController extends Controller
{
    public function teachers()
    {
        return view('admin.teachers', [
            'users' => User::where('role', 'teacher')->latest()->get(),
        ]);
    }

    public function storeTeacher(Request $request, ProvisionAccount $provisionAccount): Response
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

        return $this->activationIssuedResponse(
            user: $user,
            token: $token,
            heading: 'Teacher account created',
            summary: "Teacher account created for {$user->name}. Copy the one-time activation link below.",
            backUrl: route('admin.teachers'),
            backLabel: 'Back to teachers',
        );
    }

    public function students()
    {
        return view('admin.students', [
            'users' => User::where('role', 'student')->latest()->get(),
        ]);
    }

    public function storeStudent(Request $request, ProvisionAccount $provisionAccount): Response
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

        return $this->activationIssuedResponse(
            user: $user,
            token: $token,
            heading: 'Student account created',
            summary: "Student account created for {$user->name}. Copy the one-time activation link below.",
            backUrl: route('admin.students'),
            backLabel: 'Back to students',
        );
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
        $isTeacher = $user->role === 'teacher';

        return $this->activationIssuedResponse(
            user: $user->fresh(),
            token: $token,
            heading: 'New activation link issued',
            summary: "A new one-time activation link was generated for {$user->name}. Any previous link is now invalid.",
            backUrl: $isTeacher ? route('admin.teachers') : route('admin.students'),
            backLabel: $isTeacher ? 'Back to teachers' : 'Back to students',
        );
    }

    private function activationIssuedResponse(
        User $user,
        string $token,
        string $heading,
        string $summary,
        string $backUrl,
        string $backLabel,
    ): Response {
        // Render directly with private/no-store headers: never flash raw bearer tokens into session storage.
        return response()->view('admin.activation-link-issued', [
            'account' => $user,
            'activationUrl' => route('activate.show', $token),
            'heading' => $heading,
            'summary' => $summary,
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
        ])
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Frame-Options', 'DENY');
    }
}
