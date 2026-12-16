@extends('layouts.app')

@section('title', $pageTitle)

@section('content')
    <header class="hero">
        <h1>{{ $pageTitle }}</h1>
    </header>

    @if ($portalSection === 'courses')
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

        <section class="section panel" aria-labelledby="teacher-at-risk">
            <div class="section-heading">
                <h2 id="teacher-at-risk">At-risk early warnings</h2>
                <span class="badge">{{ $atRiskSummary['high'] ?? 0 }} high · {{ $atRiskSummary['medium'] ?? 0 }} medium</span>
            </div>
            @if (!empty($atRiskAlerts))
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Student</th>
                                <th scope="col">Course</th>
                                <th scope="col">Risk</th>
                                <th scope="col">Score</th>
                                <th scope="col">Contributing factors</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($atRiskAlerts as $alert)
                                <tr>
                                    <th scope="row">{{ $alert['student_name'] }}</th>
                                    <td><a href="{{ route('teacher.classes.show', $alert['class_id']) }}">{{ $alert['class_name'] }}</a></td>
                                    <td><span class="badge risk-{{ $alert['risk_level'] }}">{{ ucfirst($alert['risk_level']) }}</span></td>
                                    <td class="number"><strong>{{ $alert['risk_score'] }}/100</strong></td>
                                    <td>{{ implode('; ', $alert['reasons']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="muted">No students in your classes are currently flagged as medium or high risk.</p>
            @endif
        </section>

    @elseif ($portalSection === 'drafts')
        <section id="draft-assessments" class="section panel">
            <ul class="list">
                @forelse ($drafts as $assessment)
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

    @elseif ($portalSection === 'create')
        <section id="create-course" class="section panel">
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
    @endif
@endsection
