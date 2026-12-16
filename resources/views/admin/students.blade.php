@extends('layouts.app')

@section('title', 'Students')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">People</p>
            <h1>Students</h1>
            <p>Provision student accounts with a school-issued student number and a one-time activation link.</p>
        </div>
        <div class="actions">
            <a class="button" href="{{ route('admin.roster-import.index') }}">Import roster CSV</a>
            <a class="button secondary" href="{{ route('admin.classes.index') }}">Class setup</a>
        </div>
    </header>

    <section class="section panel" aria-labelledby="add-student">
        <div class="section-heading"><h2 id="add-student">Add a student</h2></div>
        <form class="form" method="POST" action="{{ route('admin.students.store') }}">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="student-name">Full name</label>
                    <input id="student-name" name="name" value="{{ old('name') }}" autocomplete="name" required>
                </div>
                <div class="field">
                    <label for="student-number">Student number</label>
                    <input id="student-number" name="student_number" value="{{ old('student_number') }}" autocomplete="off" required>
                    <small>School identifier displayed on rosters, reports, and transcripts. Students sign in with email.</small>
                </div>
                <div class="field span-2">
                    <label for="student-email">Email address</label>
                    <input id="student-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
                </div>
            </div>
            <div class="actions" style="margin-top:0;">
                <button type="submit" class="button">Create student account</button>
                <small class="muted">The account stays inactive until the activation link is used.</small>
            </div>
        </form>
    </section>

    <section class="section" aria-labelledby="student-list">
        <div class="section-heading">
            <h2 id="student-list">All students</h2>
            <span class="badge">{{ $users->count() }} total</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Student number</th>
                        <th scope="col">Email</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <th scope="row">{{ $user->name }}</th>
                            <td><span class="number">{{ $user->student_number ?? '—' }}</span></td>
                            <td>{{ $user->email }}</td>
                            <td>
                                @if ($user->is_active)
                                    <span class="badge active">Active</span>
                                @else
                                    <span class="badge pending">Pending activation</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions">
                                    @unless ($user->is_active)
                                        <form method="POST" action="{{ route('admin.users.activation-link', $user) }}">
                                            @csrf
                                            <button type="submit" class="button secondary">Generate link</button>
                                        </form>
                                    @else
                                        <span class="muted">No action needed</span>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No student accounts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
