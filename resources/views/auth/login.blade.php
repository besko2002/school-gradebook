@extends('layouts.auth')

@section('title', 'Choose your sign-in')

@section('content')
    <p class="auth-kicker">Welcome back</p>
    <h1>Choose your portal</h1>
    <p class="muted">Every account is school-managed. Pick the sign-in page that matches your role.</p>

    <div class="login-roles">
        <a class="login-role-card" href="{{ route('login.student') }}">
            <span class="login-role-icon" aria-hidden="true">S</span>
            <strong>Student</strong>
            <small>Use your school-issued student number and password.</small>
            <span class="role-arrow">Student sign-in →</span>
        </a>

        <a class="login-role-card" href="{{ route('login.teacher') }}">
            <span class="login-role-icon" aria-hidden="true">T</span>
            <strong>Teacher</strong>
            <small>Use the email address on your school account.</small>
            <span class="role-arrow">Teacher sign-in →</span>
        </a>

        <a class="login-role-card" href="{{ route('login.admin') }}">
            <span class="login-role-icon" aria-hidden="true">A</span>
            <strong>Administrator</strong>
            <small>Manage terms, sections, accounts, and class assignments.</small>
            <span class="role-arrow">Admin sign-in →</span>
        </a>
    </div>

    <p class="auth-note">
        New student with a course invite? <a href="{{ route('register') }}">Create a student account</a>.
    </p>
@endsection
