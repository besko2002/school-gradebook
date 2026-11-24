<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Sign-in landing page: choose the student, teacher, or admin portal.
     */
    public function showLoginChooser()
    {
        if (auth()->check()) {
            return redirect('/');
        }

        return view('auth.login');
    }

    public function showStudentLogin()
    {
        if (auth()->check()) {
            return redirect('/');
        }

        return view('auth.login-student');
    }

    public function showTeacherLogin()
    {
        if (auth()->check()) {
            return redirect('/');
        }

        return view('auth.login-teacher');
    }

    public function showAdminLogin()
    {
        if (auth()->check()) {
            return redirect('/');
        }

        return view('auth.login-admin');
    }

    /**
     * Student sign-in uses the school-issued student number.
     */
    public function loginStudent(Request $request)
    {
        $request->validate([
            'student_number' => 'required|string|max:255',
            'password' => 'required|string',
        ]);

        $user = User::query()
            ->where('student_number', $request->student_number)
            ->where('role', 'student')
            ->first();

        if (!$user || !$user->is_active || !Hash::check($request->password, $user->password_hash)) {
            return back()->withInput()->with('error', 'Invalid student number or password.');
        }

        return $this->completeSignIn($request, $user);
    }

    /**
     * Teacher sign-in uses email.
     */
    public function loginTeacher(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string',
        ]);

        $user = User::query()
            ->where('email', $request->email)
            ->where('role', 'teacher')
            ->first();

        if (!$user || !$user->is_active || !Hash::check($request->password, $user->password_hash)) {
            return back()->withInput()->with('error', 'Invalid email or password.');
        }

        return $this->completeSignIn($request, $user);
    }

    /**
     * Administrator sign-in uses email.
     */
    public function loginAdmin(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string',
        ]);

        $user = User::query()
            ->where('email', $request->email)
            ->where('role', 'admin')
            ->first();

        if (!$user || !$user->is_active || !Hash::check($request->password, $user->password_hash)) {
            return back()->withInput()->with('error', 'Invalid email or password.');
        }

        return $this->completeSignIn($request, $user);
    }

    /**
     * Show the one-time activation form for a newly provisioned account.
     */
    public function showActivation(Request $request, string $token)
    {
        $user = User::findByActivationToken($token);

        if (!$user) {
            return redirect()->route('login')
                ->with('error', 'This activation link is invalid or has expired. Ask an administrator for a new one.');
        }

        return view('auth.activate', [
            'token' => $token,
            'user' => $user,
        ]);
    }

    /**
     * Consume the one-time activation link and set the account password.
     */
    public function activate(Request $request, string $token)
    {
        $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = DB::transaction(function () use ($request, $token) {
            $user = User::query()
                ->where('activation_token_hash', hash('sha256', $token))
                ->lockForUpdate()
                ->first();

            if (!$user || !$user->isActivationValid()) {
                abort(422, 'This activation link is invalid or has expired.');
            }

            $user->forceFill([
                'password_hash' => Hash::make($request->password),
                'activation_token_hash' => null,
                'activation_expires_at' => null,
                'activated_at' => now(),
                'is_active' => true,
            ])->save();

            return $user;
        });

        return $this->completeSignIn($request, $user, 'Your account is now active.');
    }

    private function completeSignIn(Request $request, User $user, ?string $message = null)
    {
        auth()->login($user);
        $request->session()->regenerate();

        return redirect()->intended('/')
            ->with('success', $message ?? "Welcome, {$user->name}.");
    }
}
