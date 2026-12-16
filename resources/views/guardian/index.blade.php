@extends('layouts.guardian')
@section('title', 'Guardian semester reports')
@section('content')
<header class="hero"><h1>{{ $selected ? $selected->name.' · Published semester cards' : 'Guardian reports' }}</h1><p>Read-only access. Draft grades, quarter-only results, lessons, and quiz attempts are not available in this portal.</p></header>

@if ($selected && !empty($attendanceSummary))
<section class="section panel" aria-labelledby="guardian-attendance">
    <div class="section-heading">
        <h2 id="guardian-attendance">{{ $selected->name }} · Attendance overview</h2>
        @if ($attendanceSummary['attendance_rate'] !== null)
            <span class="badge published number">{{ $attendanceSummary['attendance_rate'] }}% attendance rate</span>
        @endif
    </div>
    @if ($attendanceSummary['total'] > 0)
        <p class="number">
            Recorded sessions: <strong>{{ $attendanceSummary['total'] }}</strong>
            · Present: {{ $attendanceSummary['present'] }}
            · Late: {{ $attendanceSummary['late'] }}
            · Excused: {{ $attendanceSummary['excused'] }}
            · Unexcused absent: {{ $attendanceSummary['absent'] }}
        </p>
    @else
        <p class="muted">No attendance records recorded for this student yet.</p>
    @endif
</section>
@endif

@if ($selected && !empty($transcriptSemesters) && $transcriptSemesters->isNotEmpty())
<section class="section" aria-labelledby="guardian-transcripts">
    <h2 id="guardian-transcripts">Official printable transcripts</h2>
    <div class="grid">
        @foreach ($transcriptSemesters as $semester)
            <article class="panel">
                <span class="badge published">Official transcript</span>
                <h3 style="margin-top:.6rem;">{{ $semester->name }}</h3>
                <p class="muted">{{ $semester->schoolYear?->name ?? 'Academic term' }}</p>
                <a class="button secondary" href="{{ route('guardian.transcript', [$selected, $semester]) }}">View official transcript</a>
            </article>
        @endforeach
    </div>
</section>
@endif

<section class="section grid">
@forelse ($reports as $report)<article class="panel"><span class="badge published">Published semester</span><h2 style="margin-top:.7rem">{{ $report->snapshot['class_name'] }}</h2><p>{{ $report->snapshot['semester_name'] }} · {{ $report->snapshot['school_year'] }}</p><a class="button secondary" href="{{ route('guardian.report', [$selected, $report]) }}">View published report card</a></article>
@empty<p class="panel empty">{{ $selected ? 'No published semester report cards for this student.' : 'No students are actively linked. Contact the school.' }}</p>@endforelse
</section>
@endsection
