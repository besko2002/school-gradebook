<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'School Gradebook') · School Gradebook</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' rx='5' fill='%23ffd43d'/%3E%3Cpath d='M8 4h9a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z' fill='%23fffdf8' stroke='%2317140f' stroke-width='1.6'/%3E%3Cpath d='M9 4v16M5 8h4M5 12h4' stroke='%2317140f' stroke-width='1.6'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ asset('portal.css') }}">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to content</a>
@php
    $user = auth()->user();
    $initials = \Illuminate\Support\Str::of($user->name)
        ->explode(' ')
        ->filter()
        ->map(fn ($part) => mb_substr($part, 0, 1))
        ->take(2)
        ->implode('');
@endphp
<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="{{ url('/') }}">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 3h11a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H7a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/>
                    <path d="M8 3v18M4 8h4M4 12h4M4 16h4"/>
                </svg>
            </span>
            <span class="brand-text">
                <strong>School Gradebook</strong>
                <small>{{ ucfirst($user->role) }} portal</small>
            </span>
        </a>

        <nav class="sidebar-nav" aria-label="Primary navigation">
            @if ($user->role === 'admin')
                <div class="nav-group">
                    <p class="nav-group-title">Overview</p>
                    <a class="nav-link" href="{{ route('admin.dashboard') }}" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard</a>
                </div>

                <div class="nav-group">
                    <p class="nav-group-title">Academic setup</p>
                    <a class="nav-link" href="{{ route('admin.school-years.index') }}" @if (request()->routeIs('admin.school-years.*')) aria-current="page" @endif>School years</a>
                    <a class="nav-link" href="{{ route('admin.semesters.index') }}" @if (request()->routeIs('admin.semesters.*')) aria-current="page" @endif>Semesters</a>
                    <a class="nav-link" href="{{ route('admin.quarters.index') }}" @if (request()->routeIs('admin.quarters.*')) aria-current="page" @endif>Quarters</a>
                    <a class="nav-link" href="{{ route('admin.sections.index') }}" @if (request()->routeIs('admin.sections.*')) aria-current="page" @endif>Sections</a>
                </div>

                <div class="nav-group">
                    <p class="nav-group-title">People</p>
                    <a class="nav-link" href="{{ route('admin.teachers') }}" @if (request()->routeIs('admin.teachers*')) aria-current="page" @endif>Teachers</a>
                    <a class="nav-link" href="{{ route('admin.students') }}" @if (request()->routeIs('admin.students*')) aria-current="page" @endif>Students</a>
                    <a class="nav-link" href="{{ route('admin.roster-import.index') }}" @if (request()->routeIs('admin.roster-import.*')) aria-current="page" @endif>Roster import</a>
                    <a class="nav-link" href="{{ route('admin.guardians.index') }}" @if (request()->routeIs('admin.guardians.*')) aria-current="page" @endif>Guardians</a>
                </div>

                <div class="nav-group">
                    <p class="nav-group-title">Classes</p>
                    <a class="nav-link" href="{{ route('admin.classes.index') }}" @if (request()->routeIs('admin.classes.*')) aria-current="page" @endif>Class setup</a>
                </div>
            @elseif ($user->role === 'teacher')
                <div class="nav-group">
                    <p class="nav-group-title">Teaching</p>
                    <a class="nav-link" href="{{ route('teacher.dashboard') }}" @if ((request()->routeIs('teacher.dashboard') && ($portalSection ?? null) === 'courses') || request()->routeIs('teacher.classes.show', 'learning.*')) aria-current="page" @endif>My courses</a>
                    <a class="nav-link" href="{{ route('teacher.dashboard', ['view' => 'drafts']) }}" @if (request()->routeIs('teacher.dashboard') && ($portalSection ?? null) === 'drafts') aria-current="page" @endif>Draft assessments</a>
                    <a class="nav-link" href="{{ route('teacher.announcements.index') }}" @if (request()->routeIs('teacher.announcements.*')) aria-current="page" @endif>Announcements</a>
                </div>
                <div class="nav-group">
                    <p class="nav-group-title">Course setup</p>
                    <a class="nav-link" href="{{ route('teacher.dashboard', ['view' => 'create']) }}" @if (request()->routeIs('teacher.dashboard') && ($portalSection ?? null) === 'create') aria-current="page" @endif>Create a course</a>
                </div>
            @else
                <div class="nav-group">
                    <p class="nav-group-title">Learning</p>
                    <a class="nav-link" href="{{ route('student.results') }}" @if ((request()->routeIs('student.results') && ($portalSection ?? null) === 'courses') || request()->routeIs('student.classes.show', 'learning.*')) aria-current="page" @endif>My courses</a>
                    <a class="nav-link" href="{{ route('student.attendance') }}" @if (request()->routeIs('student.attendance', 'student.classes.attendance')) aria-current="page" @endif>My attendance</a>
                    <a class="nav-link" href="{{ route('student.results', ['view' => 'join']) }}" @if (request()->routeIs('student.results') && ($portalSection ?? null) === 'join') aria-current="page" @endif>Join a course</a>
                    <a class="nav-link" href="{{ route('student.announcements.index') }}" @if (request()->routeIs('student.announcements.*')) aria-current="page" @endif>Announcements</a>
                </div>
                <div class="nav-group">
                    <p class="nav-group-title">Grades</p>
                    <a class="nav-link" href="{{ route('student.results', ['view' => 'grades']) }}" @if (request()->routeIs('student.results') && ($portalSection ?? null) === 'grades') aria-current="page" @endif>Recent grades</a>
                    <a class="nav-link" href="{{ route('student.reports') }}" @if (request()->routeIs('student.reports', 'quarters.report', 'semester.report', 'student.transcript')) aria-current="page" @endif>Published reports</a>
                </div>
            @endif
        </nav>

        <div class="sidebar-footer">
            <div class="account">
                <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                <span class="account-copy">
                    <strong>{{ $user->name }}</strong>
                    <small>{{ ucfirst($user->role) }}</small>
                </span>
            </div>
            <form method="POST" action="{{ route('sign-out') }}">
                @csrf
                <button type="submit" class="signout">Sign out</button>
            </form>
        </div>
    </aside>

    <div class="workspace">
        <header class="workspace-bar">
            <span>{{ ucfirst($user->role) }} portal · {{ now()->format('l, F j, Y') }}</span>
            <span class="workspace-account">{{ $user->email ?? $user->student_number }}</span>
        </header>

        <main class="main" id="main-content" tabindex="-1">
            @include('layouts.messages')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
