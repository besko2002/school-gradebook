<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sign in') · School Gradebook</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' rx='5' fill='%23ffd43d'/%3E%3Cpath d='M8 4h9a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z' fill='%23fffdf8' stroke='%2317140f' stroke-width='1.6'/%3E%3Cpath d='M9 4v16M5 8h4M5 12h4' stroke='%2317140f' stroke-width='1.6'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ asset('portal.css') }}">
</head>
<body class="auth-body">
<div class="auth-shell">
    <header class="auth-header">
        <a class="brand brand-light" href="{{ route('login') }}">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 3h11a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H7a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/>
                    <path d="M8 3v18M4 8h4M4 12h4M4 16h4"/>
                </svg>
            </span>
            <span class="brand-text">
                <strong>School Gradebook</strong>
                <small>School-managed accounts</small>
            </span>
        </a>
        <span class="auth-header-note">Warm, clear, and built for the whole school</span>
    </header>

    <main class="auth-main">
        @include('layouts.messages')
        @yield('content')
    </main>

    <footer class="auth-footer">
        <span>School Gradebook</span>
        <span>Students, teachers, and administrators</span>
    </footer>
</div>
</body>
</html>
