@extends('layouts.auth')

@section('title', 'Student sign-in')

@section('content')
    <a class="back-link" href="{{ route('login') }}">← All sign-in options</a>
    <p class="auth-kicker">Student portal</p>
    <h1>Student sign-in</h1>
    <p class="muted">Enter the student number your school issued, then your password.</p>

    <form method="POST" action="{{ route('login.student.submit') }}" class="auth-form">
        @csrf
        <div class="field">
            <label for="student-number">Student number</label>
            <input id="student-number" type="text" name="student_number" value="{{ old('student_number') }}"
                   autocomplete="username" inputmode="text" required autofocus>
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
        </div>

        <button class="button" type="submit">Sign in as student</button>
    </form>

    <p class="auth-note">
        Activating a new account? Open the one-time link from your administrator.
        Teacher or staff? <a href="{{ route('login.teacher') }}">Use the teacher portal</a>.
    </p>
@endsection
