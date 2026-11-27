<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="referrer" content="no-referrer">
<title>@yield('title', 'Guardian reports') · School Gradebook</title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' rx='5' fill='%23ffd43d'/%3E%3Cpath d='M7 4h11v16H7zM10 4v16' fill='none' stroke='%2317140f' stroke-width='2'/%3E%3C/svg%3E">
<link rel="stylesheet" href="{{ asset('portal.css') }}">
</head><body>
<a class="skip-link" href="#main-content">Skip to content</a>
@php($guardian = request()->attributes->get('guardian_profile'))
<div class="shell"><aside class="sidebar">
<a class="brand" href="{{ route('guardian.index') }}"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h11a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H7a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/><path d="M8 3v18M4 8h4M4 12h4M4 16h4"/></svg></span><span class="brand-text"><strong>School Gradebook</strong><small>Guardian portal</small></span></a>
<nav class="sidebar-nav" aria-label="Guardian navigation"><div class="nav-group"><p class="nav-group-title">Read-only access</p><a class="nav-link" aria-current="page" href="{{ route('guardian.index') }}">Published semester cards</a></div></nav>
<div class="sidebar-footer"><div class="account"><span class="avatar" aria-hidden="true">G</span><span class="account-copy"><strong>{{ $guardian->name }}</strong><small>Guardian · Read only</small></span></div>
<form method="POST" action="{{ route('guardian.logout') }}">@csrf<button class="signout">Sign out of guardian portal</button></form></div>
</aside>
<div class="workspace"><header class="workspace-bar"><span>Guardian portal · Read-only published reports</span></header><main class="main" id="main-content" tabindex="-1">
<section class="panel section"><form class="form" method="GET" action="{{ route('guardian.index') }}"><div class="field"><label for="linked-student">Linked student</label><select id="linked-student" name="student_id" @disabled($students->isEmpty())>
@forelse ($students as $student)<option value="{{ $student->id }}" @selected($selected?->id === $student->id)>{{ $student->name }} · {{ $student->student_number }}</option>@empty<option>No active student links</option>@endforelse
</select></div><div><button class="button secondary" @disabled($students->isEmpty())>View student reports</button></div></form></section>
@yield('content')
</main></div></div>
<script>window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });</script>
</body></html>
