@extends('layouts.app')
@section('title', $classroom->name.' · Learning')
@section('content')
<header class="hero with-action">
    <div><p class="auth-kicker">Class workspace · {{ $classroom->semester }}</p><h1>{{ $classroom->name }}</h1><p>Lessons, materials, and timed quizzes.</p></div>
    <a class="button secondary" href="{{ $teacher ? route('teacher.classes.show', $classroom) : route('student.classes.show', $classroom) }}">Gradebook</a>
</header>
<section class="section">
    <div class="section-heading"><h2>Lessons</h2>@if ($teacher)<a class="button" href="{{ route('lessons.create', $classroom) }}">Create lesson</a>@endif</div>
    <div class="grid">
    @forelse ($lessons as $lesson)
        <article class="panel">
            <span class="badge {{ $lesson->published_at ? 'published' : 'draft' }}">{{ $lesson->published_at ? 'Published' : 'Draft' }}</span>
            <h3 style="margin-top:.7rem"><a href="{{ route('lessons.show', $lesson) }}">{{ $lesson->title }}</a></h3>
            @if (in_array($lesson->id, $completed))<p class="badge active">Complete</p>@endif
            @if ($teacher)
                <div class="actions"><a href="{{ route('lessons.edit', $lesson) }}">Edit lesson</a>
                @unless ($lesson->published_at)<form method="POST" action="{{ route('lessons.publish', $lesson) }}">@csrf<button class="button">Publish lesson</button></form>@endunless</div>
            @endif
        </article>
    @empty
        <p class="panel empty">No {{ $teacher ? '' : 'published' }} lessons yet.</p>
    @endforelse
    </div>
</section>
<section class="section">
    <div class="section-heading"><h2>Quizzes</h2>@if ($teacher)<a class="button" href="{{ route('quizzes.create', $classroom) }}">Create quiz</a>@endif</div>
    <div class="grid">
    @forelse ($quizzes as $quiz)
        <article class="panel">
            <span class="badge {{ $quiz->published_at ? 'published' : 'draft' }}">{{ $quiz->published_at ? 'Published' : 'Draft' }}</span>
            <h3 style="margin-top:.7rem">{{ $quiz->title }}</h3><p class="muted">{{ $quiz->duration_minutes }} minutes · {{ count($quiz->questions) }} questions · One attempt</p>
            <div class="actions">
            @if ($teacher)
                <a href="{{ route('quizzes.review', $quiz) }}">Review attempts</a>
                @unless ($quiz->published_at)
                    <a href="{{ route('quizzes.edit', $quiz) }}">Edit quiz</a>
                    <form method="POST" action="{{ route('quizzes.publish', $quiz) }}">@csrf<button class="button">Publish quiz</button></form>
                @endunless
            @else
                <form method="POST" action="{{ route('quizzes.start', $quiz) }}">@csrf<button class="button">Start / resume quiz</button></form>
            @endif
            </div>
        </article>
    @empty
        <p class="panel empty">No {{ $teacher ? '' : 'published' }} quizzes yet.</p>
    @endforelse
    </div>
</section>
@endsection
