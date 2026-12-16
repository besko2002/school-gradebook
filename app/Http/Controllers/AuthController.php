<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin()
    {
        return auth()->check() ? redirect('/') : view('auth.login');
    }

    public function redirectToLogin(): RedirectResponse
    {
        return redirect()->route('login');
    }

    public function redirectRegister(Request $request): RedirectResponse
    {
        $token = $request->query('invite');

        if (is_string($token) && $token !== '') {
            return redirect()->route('student.invites.show', ['token' => $token]);
        }

        return redirect()->route('login');
    }

    public function signOut(Request $request): RedirectResponse
    {
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function login(Request $request)
    {
        $request->mergeIfMissing([
            'identifier' => $request->input('email'),
        ]);
        $data = $request->validate([
            'identifier' => 'required|email|max:255',
            'password' => 'required|string',
        ]);

        $identifier = $data['identifier'];
        $accounts = User::query()
            ->whereIn('role', ['student', 'teacher', 'admin'])
            ->where('email', $identifier)
            ->get()
            ->filter(fn (User $user) => $user->is_active && password_verify($data['password'], $user->password_hash));

        if ($accounts->count() !== 1) {
            return redirect()->route('login')->withInput(['identifier' => $identifier])
                ->with('error', 'Invalid email or password.');
        }

        return $this->completeSignIn($request, $accounts->sole());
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
