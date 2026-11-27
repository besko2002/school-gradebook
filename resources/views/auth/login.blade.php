@extends('layouts.auth')

@section('title', 'Sign in')
@section('body-class', 'gradebook-login')

@section('content')
    <h1>Sign in</h1>

    <form method="POST" action="{{ route('login.post') }}" class="auth-form">
        @csrf
        <div class="field">
            <label for="identifier">Email</label>
            <input id="identifier" type="email" name="identifier" value="{{ old('identifier') }}"
                   autocomplete="username" required>
        </div>

        <div class="field">
            <label for="password">Password</label>
            <div class="login-password">
                <input id="password" type="password" name="password" autocomplete="current-password" required>
                <button class="login-password-toggle" type="button" aria-label="Show password" aria-controls="password" hidden>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                </button>
            </div>
        </div>

        <button class="button" type="submit">Sign in</button>
    </form>

@endsection

@section('aside')
    <aside class="login-art" aria-hidden="true">
        <div class="login-illustration">
            <div class="login-art-tabs"><span></span><span></span></div>
            <div class="login-art-sheet">
                @foreach (range(1, 3) as $row)
                    <div class="login-art-row"><span></span><i></i></div>
                @endforeach
            </div>
        </div>
    </aside>
@endsection

@section('scripts')
    <script src="{{ asset('gradebook-login.js') }}" defer></script>
@endsection
