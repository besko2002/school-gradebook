@extends('layouts.app')

@section('title', 'My courses')

@section('content')
    <header class="hero with-action">
        <div>
            <h1>My courses</h1>
            <p>Welcome, {{ $user->name }}. See what you’re enrolled in and how you’re doing.</p>
        </div>
        <a class="button secondary" href="#join-course">Join a course</a>
    </header>

    <section class="section" aria-labelledby="enrolled-courses">
        <div class="section-heading">
            <h2 id="enrolled-courses">Enrolled courses</h2>
        </div>
        <div class="grid">
            @forelse ($classrooms as $classroom)
                <a class="course-card" href="{{ route('student.classes.show', $classroom) }}">
                    <span class="course-code">{{ $classroom->code }}</span>
                    <h3>{{ $classroom->name }}</h3>
                    <small>{{ $classroom->teacher?->name ?? 'Teacher pending' }} · {{ $classroom->semester }}</small>
                    <span class="open">View course <span aria-hidden="true">→</span></span>
                </a>
            @empty
                <div class="panel empty">You haven’t joined a course yet. Use an invite from your teacher to get started.</div>
            @endforelse
        </div>
    </section>

    <div class="split">
        <section class="section panel" aria-labelledby="recent-grades">
            <div class="section-heading"><h2 id="recent-grades">Recent grades</h2></div>
            <ul class="list">
                @forelse ($grades as $grade)
                    <li>
                        <div>
                            <strong>{{ $grade['title'] }}</strong>
                            <small>{{ $grade['course_name'] ?? '' }}{{ isset($grade['course_name'], $grade['published_at']) ? ' · ' : '' }}{{ isset($grade['published_at']) ? \Illuminate\Support\Carbon::parse($grade['published_at'])->toFormattedDateString() : '' }}</small>
                        </div>
                        <span class="badge published number">{{ $grade['score'] }} / {{ $grade['max_score'] }}</span>
                    </li>
                @empty
                    <li class="muted">Published grades will appear here.</li>
                @endforelse
            </ul>
        </section>

        <section class="section panel" aria-labelledby="join-course">
            <h2 id="join-course">Join a course</h2>
            <p class="muted">Paste the invite link or code your teacher shared.</p>
            <form class="form" method="POST" action="{{ route('student.classes.join') }}">
                @csrf
                <div class="field">
                    <label for="invite-token">Course invite</label>
                    <input name="invite_token" id="invite-token" value="{{ old('invite_token', request('invite')) }}" autocomplete="off" required>
                </div>
                <div><button class="button" type="submit">Join course</button></div>
            </form>
        </section>
    </div>
@endsection
