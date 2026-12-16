@extends('layouts.app')
@section('title', 'My published reports')
@section('content')
<header class="hero">
    <h1>My published reports</h1>
    <p>Only your published results are listed. Your historical grades remain in each course's gradebook.</p>
</header>

@if (!empty($standing) && ($standing['course_count'] ?? 0) > 0)
    <section class="stat-grid" aria-label="Cumulative academic standing">
        <div class="stat-card">
            <span class="stat-value number">{{ $standing['gpa'] }}</span>
            <span class="stat-label">Cumulative GPA</span>
        </div>
        <div class="stat-card">
            <span class="stat-value number">{{ $standing['total_credits'] }}</span>
            <span class="stat-label">Credits completed</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $standing['standing'] }}</span>
            <span class="stat-label">Standing</span>
        </div>
    </section>
@endif

@if (!empty($transcriptSemesters) && $transcriptSemesters->isNotEmpty())
    <section class="section" aria-labelledby="official-transcripts">
        <h2 id="official-transcripts">Official printable transcripts</h2>
        <div class="grid">
            @foreach ($transcriptSemesters as $semester)
                <article class="panel">
                    <span class="badge published">Verified transcript</span>
                    <h3 style="margin-top:.6rem;">{{ $semester->name }}</h3>
                    <p class="muted">{{ $semester->schoolYear?->name ?? 'Academic term' }}</p>
                    <a class="button secondary" href="{{ route('student.transcript', $semester) }}">Open printable transcript</a>
                </article>
            @endforeach
        </div>
    </section>
@endif

<section class="section"><h2>Quarter grades</h2><div class="grid">@forelse ($quarters as $publication)<article class="panel"><h3>{{ $publication->snapshot['class_name'] }} · {{ $publication->snapshot['quarter_name'] }}</h3><p>{{ $publication->snapshot['semester_name'] }}</p><a href="{{ route('quarters.report', $publication) }}">View quarter breakdown</a></article>@empty<p class="panel empty">No published quarter grades yet.</p>@endforelse</div></section>
<section class="section"><h2>Semester report cards</h2><div class="grid">@forelse ($reports as $publication)<article class="panel"><h3>{{ $publication->snapshot['class_name'] }} · {{ $publication->snapshot['semester_name'] }}</h3><a href="{{ route('semester.report', $publication) }}">View semester report card</a></article>@empty<p class="panel empty">No published semester report cards yet.</p>@endforelse</div></section>
@endsection
