@extends('layouts.auth')

@section('title', 'Activate your account')

@section('content')
    <p class="auth-kicker">One-time activation</p>
    <h1>Activate your account</h1>
    <p class="muted">
        Welcome, <strong>{{ $user->name }}</strong>.
        @if ($user->role === 'student')
            Your student number is <strong>{{ $user->student_number }}</strong>.
        @else
            Your account email is <strong>{{ $user->email }}</strong>.
        @endif
        Set a password to finish activating your {{ $user->role }} account.
    </p>

    <form method="POST" action="{{ route('activate.submit', $token) }}" class="auth-form">
        @csrf
        <div class="field">
            <label for="password">New password</label>
            <input id="password" type="password" name="password" autocomplete="new-password"
                   minlength="8" required autofocus>
            <small>At least 8 characters.</small>
        </div>

        <div class="field">
            <label for="password_confirmation">Confirm new password</label>
            <input id="password_confirmation" type="password" name="password_confirmation"
                   autocomplete="new-password" minlength="8" required>
        </div>

        <button class="button" type="submit">Activate account</button>
    </form>

    <p class="auth-note">
        This link can be used once and expires 48 hours after it was issued.
        If it has expired, ask your administrator for a new link.
    </p>
@endsection
