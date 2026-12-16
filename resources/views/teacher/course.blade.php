@extends('layouts.app')

@section('title', $classroom->name)

@section('content')
    <header class="page-heading hero">
        <a class="back" href="{{ route('teacher.dashboard') }}">← Teaching dashboard</a>
        <h1>{{ $classroom->name }}</h1>
        <p>{{ $classroom->code }} · {{ $classroom->semester }}</p>
    </header>

    <nav class="actions section" aria-label="Class workspace">
        <a class="button" href="{{ route('quarters.index', $classroom) }}">Quarter gradebooks</a>
        <a class="button secondary" href="{{ route('learning.index', $classroom) }}">Lessons &amp; quizzes</a>
        <a class="button secondary" href="{{ route('attendance.index', $classroom) }}">Attendance</a>
    </nav>
    <div class="split">
        <section class="section panel" aria-labelledby="gradebook">
            <div class="section-heading"><h2 id="gradebook">Historical gradebook</h2></div>
            <p class="muted">Unassigned legacy assessments remain here. Use Quarter gradebooks for weighted grades and report cards.</p>
            <p class="muted">Each assessment uses the roster from the day it was created. New enrollments apply to future assessments.</p>

            <details>
                <summary>Create an assessment</summary>
                <form class="form" method="POST" action="{{ route('teacher.assessments.store', $classroom) }}">
                    @csrf
                    <div class="field">
                        <label for="assessment-title">Assessment title</label>
                        <input id="assessment-title" name="title" value="{{ old('title') }}" required>
                    </div>
                    <div class="field">
                        <label for="max-score">Maximum score</label>
                        <input id="max-score" name="max_score" type="number" min="1" value="{{ old('max_score', 100) }}" required>
                    </div>
                    <div class="field">
                        <label for="assessment-category">Category</label>
                        <select id="assessment-category" name="category">
                            @foreach (\App\Models\Assessment::CATEGORIES as $value => $label)
                                <option value="{{ $value }}" @selected(old('category', 'general') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><button type="submit" class="button">Create assessment</button></div>
                </form>
            </details>
        </section>

        <section class="section panel" aria-labelledby="course-roster">
            <div class="section-heading"><h2 id="course-roster">Roster</h2></div>
            <ul class="list">
                @forelse ($classroom->enrollments->where('status', 'active') as $enrollment)
                    <li>{{ $enrollment->student?->name ?? 'Student' }}</li>
                @empty
                    <li class="muted">No students have joined yet.</li>
                @endforelse
            </ul>

            <div class="actions">
                <form method="POST" action="{{ route('teacher.invites.store', $classroom) }}">
                    @csrf
                    <button type="submit" class="button secondary">Generate invite</button>
                </form>
                @if ($classroom->activeInvite)
                    <form method="POST" action="{{ route('teacher.invites.revoke', $classroom->activeInvite) }}">
                        @csrf
                        <button type="submit" class="button secondary">Revoke active invite</button>
                    </form>
                @endif
            </div>
        </section>
    </div>

    @if (!empty($atRiskStudents))
        <section class="section panel" aria-labelledby="class-at-risk">
            <div class="section-heading">
                <h2 id="class-at-risk">At-risk students in this class</h2>
                <span class="badge">{{ $atRiskSummary['high'] ?? 0 }} high · {{ $atRiskSummary['medium'] ?? 0 }} medium</span>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Risk</th>
                            <th scope="col">Score</th>
                            <th scope="col">Contributing factors</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($atRiskStudents as $alert)
                            <tr>
                                <th scope="row">{{ $alert['student_name'] }}</th>
                                <td><span class="badge risk-{{ $alert['risk_level'] }}">{{ ucfirst($alert['risk_level']) }}</span></td>
                                <td class="number"><strong>{{ $alert['risk_score'] }}/100</strong></td>
                                <td>{{ implode('; ', $alert['reasons']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="section" aria-labelledby="course-assessments">
        <div class="section-heading">
            <h2 id="course-assessments">Assessments</h2>
            <nav class="grade-filters" aria-label="Assessment filters">
                <a href="{{ route('teacher.classes.show', $classroom) }}#course-assessments" @if (!$needsGrading) aria-current="page" @endif>All</a>
                <a href="{{ route('teacher.classes.show', ['classroom' => $classroom, 'needs_grading' => 1]) }}#course-assessments" @if ($needsGrading) aria-current="page" @endif>Needs grading</a>
            </nav>
        </div>
        @forelse ($assessmentGroups as $category => $assessments)
            <h3 class="assessment-category">{{ \App\Models\Assessment::CATEGORIES[$category] }}</h3>
            @foreach ($assessments as $assessment)
            @php
                $published = $assessment->status === 'published';
                $gradedCount = $assessment->grades->whereNotNull('score')->count();
                $rosterCount = $assessment->grades->count();
            @endphp
            <details class="panel section" id="assessment-{{ $assessment->id }}">
                <summary>{{ $assessment->title }} <span class="badge{{ $published ? ' published' : '' }}">{{ ucfirst($assessment->status) }}</span> <small>{{ $gradedCount }} of {{ $rosterCount }} graded</small></summary>
                <p class="muted">{{ $assessment->max_score }} points possible</p>
                @if ($rosterCount)
                    <form method="POST" action="{{ route('teacher.assessments.scores', $assessment) }}">
                        @csrf
                        <div class="table-scroll" tabindex="0" aria-label="Assessment scores">
                            <table>
                                <thead><tr><th scope="col">Student</th><th scope="col">Score</th></tr></thead>
                                <tbody>
                                    @foreach ($assessment->grades as $grade)
                                        <tr>
                                            <th scope="row">{{ $grade->student?->name ?? 'Student' }}</th>
                                            <td>
                                                @if ($published)
                                                    <span class="number">{{ $grade->score }} / {{ $assessment->max_score }}</span>
                                                @else
                                                    <input type="hidden" name="grades[{{ $loop->index }}][student_id]" value="{{ $grade->student_id }}">
                                                    <input class="score-input" name="grades[{{ $loop->index }}][score]" type="number" min="0" max="{{ $assessment->max_score }}" value="{{ $grade->score }}" aria-label="Score for {{ $grade->student?->name ?? 'student' }}">
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @unless ($published)
                            <div class="actions"><button type="submit" class="button">Save scores</button></div>
                        @endunless
                    </form>
                    @unless ($published)
                        <form class="actions" method="POST" action="{{ route('teacher.assessments.publish', $assessment) }}">
                            @csrf
                            <button type="submit" class="button secondary" @disabled($gradedCount !== $rosterCount)>Publish results</button>
                        </form>
                    @endunless
                @else
                    <p class="muted">There were no students in the roster when this assessment was created.</p>
                @endif
            </details>
            @endforeach
        @empty
            <div class="panel empty">{{ $needsGrading ? 'No assessments have scores waiting to be entered.' : 'Create an assessment to start recording grades.' }}</div>
        @endforelse
    </section>
@endsection
