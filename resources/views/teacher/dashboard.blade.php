@extends('layouts.app')

@section('title', 'Teaching dashboard')

@section('content')
    <header class="hero with-action">
        <div>
            <h1>Teaching dashboard</h1>
            <p>Welcome, {{ $user->name }}. Manage your courses, rosters, and grades.</p>
        </div>
        <a class="button secondary" href="#create-course">Create a course</a>
    </header>

    <section class="section" aria-labelledby="teaching-courses">
        <div class="section-heading"><h2 id="teaching-courses">Courses</h2></div>
        <div class="grid">
            @forelse ($classrooms as $classroom)
                <a class="course-card" href="{{ route('teacher.classes.show', $classroom) }}">
                    <span class="course-code">{{ $classroom->code }}</span>
                    <h3>{{ $classroom->name }}</h3>
                    <small>{{ $classroom->semester }}</small>
                    <span class="open">Open gradebook <span aria-hidden="true">→</span></span>
                </a>
            @empty
                <div class="panel empty">Create a course to start inviting students and publishing grades.</div>
            @endforelse
        </div>
    </section>

    <div class="split">
        <section class="section panel" aria-labelledby="draft-assessments">
            <div class="section-heading"><h2 id="draft-assessments">Draft assessments</h2></div>
            <ul class="list">
                @forelse (($drafts ?? $classrooms->flatMap->assessments->where('status', 'draft')) as $assessment)
                    <li>
                        <div>
                            <strong>{{ $assessment->title }}</strong>
                            <small>{{ $assessment->classroom?->name }}</small>
                        </div>
                        <a href="{{ $assessment->quarter_gradebook_id ? route('quarters.show', $assessment->quarter_gradebook_id) : route('teacher.classes.show', $assessment->class_id).'#assessment-'.$assessment->id }}">Grade</a>
                    </li>
                @empty
                    <li class="muted">No draft assessments.</li>
                @endforelse
            </ul>
        </section>

        <section class="section panel" aria-labelledby="create-course">
            <h2 id="create-course">Create a course</h2>
            <form class="form" method="POST" action="{{ route('teacher.classes.store') }}">
                @csrf
                <div class="field">
                    <label for="course-name">Course name</label>
                    <input id="course-name" name="name" value="{{ old('name') }}" placeholder="e.g. Computer Science" required>
                </div>
                <div class="field">
                    <label for="course-semester">Term</label>
                    <input id="course-semester" name="semester" value="{{ old('semester') }}" placeholder="e.g. Spring 2027" required>
                </div>
                <div class="field">
                    <label for="course-code">Course code <small>(optional)</small></label>
                    <input id="course-code" name="code" value="{{ old('code') }}" placeholder="e.g. CS101">
                </div>
                <div><button type="submit" class="button">Create course</button></div>
            </form>
        </section>
    </div>
@endsection
