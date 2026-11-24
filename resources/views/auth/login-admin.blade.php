@extends('layouts.auth')

@section('title', 'Administrator sign-in')

@section('content')
    <a class="back-link" href="{{ route('login') }}">← All sign-in options</a>
    <p class="auth-kicker">Administrator portal</p>
    <h1>Admin sign-in</h1>
    <p class="muted">Set up academic terms, provision accounts, and assign classes.</p>

    <form method="POST" action="{{ route('login.admin.submit') }}" class="auth-form">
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

        <button class="button" type="submit">Sign in as administrator</button>
    </form>

    <p class="auth-note">
        Teachers use the <a href="{{ route('login.teacher') }}">teacher portal</a>.
        Students use the <a href="{{ route('login.student') }}">student portal</a>.
    </p>
@endsection
