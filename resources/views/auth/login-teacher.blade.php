@extends('layouts.auth')

@section('title', 'Teacher sign-in')

@section('content')
    <a class="back-link" href="{{ route('login') }}">← All sign-in options</a>
    <p class="auth-kicker">Teacher portal</p>
    <h1>Teacher sign-in</h1>
    <p class="muted">Use the email address on your school account.</p>

    <form method="POST" action="{{ route('login.teacher.submit') }}" class="auth-form">
        @csrf
        <div class="field">
            <label for="email">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}"
                   autocomplete="username" required autofocus>
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
        </div>

        <button class="button" type="submit">Sign in as teacher</button>
    </form>

    <p class="auth-note">
        Students sign in with a student number on the
        <a href="{{ route('login.student') }}">student portal</a>.
        Administrators use the <a href="{{ route('login.admin') }}">admin portal</a>.
    </p>
@endsection
