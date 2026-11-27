@extends('layouts.app')

@section('title', $pageTitle)

@section('content')
    <header class="hero">
        <h1>{{ $pageTitle }}</h1>
    </header>

    @if ($portalSection === 'courses')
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

    @elseif ($portalSection === 'grades')
        <section id="recent-grades" class="section panel">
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

    @elseif ($portalSection === 'join')
        <section id="join-course" class="section panel">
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
    @endif
@endsection
