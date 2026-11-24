@extends('layouts.auth')

@section('title', 'Create student account')

@section('content')
    <p class="auth-kicker">Course invite</p>
    <h1>Create student account</h1>
    <p class="muted">
        @if (isset($classroom))
            Create an account to join <strong>{{ $classroom->name }}</strong>.
        @else
            After signing up, join a course with an invite from your teacher.
        @endif
    </p>

    <form method="POST" action="{{ route('register.post') }}" class="auth-form">
        @csrf
        @if (request()->filled('invite'))
            <input type="hidden" name="invite_token" value="{{ request('invite') }}">
        @endif
        <div class="field">
            <label for="name">Full name</label>
            <input id="name" name="name" autocomplete="name" value="{{ old('name') }}" required>
        </div>
        <div class="field">
            <label for="email">Email address</label>
            <input id="email" type="email" name="email" autocomplete="username" value="{{ old('email') }}" required>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" autocomplete="new-password" minlength="8" required>
        </div>
        <div class="field">
            <label for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required>
        </div>
        <button class="button" type="submit">Create account</button>
    </form>

    <p class="auth-note">Already registered? <a href="{{ route('login') }}">Sign in</a>.</p>
@endsection
