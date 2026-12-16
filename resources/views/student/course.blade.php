@extends('layouts.app')

@section('title', $classroom->name)

@section('content')
    @php
        $categories = \App\Models\Assessment::CATEGORIES;
        $selected = request()->query('category');
        $selected = is_string($selected) && isset($categories[$selected]) ? $selected : null;
        $visibleGroups = $selected === null ? $gradeGroups : $gradeGroups->only($selected);
        $selectedGrades = $visibleGroups->flatten(1);
        $displayEarned = $selected === null ? $earnedPoints : $selectedGrades->sum('score');
        $displayPossible = $selected === null ? $possiblePoints : $selectedGrades->sum('max_score');
    @endphp

    <div class="grade-record">
        <nav class="record-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('student.results') }}">My courses</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ $classroom->name }}</span>
        </nav>

        <nav class="actions" aria-label="Class workspace">
            <a class="button" href="{{ route('learning.index', $classroom) }}">Lessons &amp; quizzes</a>
            <a class="button secondary" href="{{ route('student.classes.attendance', $classroom) }}">Attendance</a>
        </nav>
        <header class="panel record-header">
            <span class="record-icon" aria-hidden="true"><span class="brand-glyph"></span></span>
            <div>
                <h1>{{ $classroom->name }}</h1>
                <p class="muted">{{ $classroom->code }} · {{ $classroom->semester }} · {{ $classroom->teacher?->name ?? 'Teacher pending' }}</p>
            </div>
        </header>

        <nav class="record-tabs" aria-label="Grade categories">
            <a href="{{ route('student.classes.show', $classroom) }}" @if ($selected === null) aria-current="page" @endif>Overall grade</a>
            @foreach ($categories as $category => $label)
                <a href="{{ route('student.classes.show', ['classroom' => $classroom, 'category' => $category]) }}" @if ($selected === $category) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <section class="panel record-panel" aria-labelledby="current-grade">
            <header class="record-summary">
                <div>
                    <h2 id="current-grade">{{ $selected === null ? 'Current grade' : $categories[$selected] }}</h2>
                    <p class="muted">Based on published assessments</p>
                </div>
                <div class="record-total">
                    @if ($displayPossible > 0)
                        <strong>{{ round($displayEarned / $displayPossible * 100, 1) }}%</strong>
                        <span>{{ $displayEarned }} / {{ $displayPossible }} points</span>
                    @else
                        <strong class="record-empty">No grades yet</strong>
                    @endif
                </div>
            </header>

            <h3 id="published-grades">Published grades</h3>
            @forelse ($visibleGroups as $category => $grades)
                <section class="record-group" aria-labelledby="grade-category-{{ $category }}">
                    <h4 id="grade-category-{{ $category }}">{{ $categories[$category] }}</h4>
                    <div class="table-scroll" tabindex="0" aria-labelledby="grade-category-{{ $category }}">
                        <table>
                            <thead><tr><th scope="col">Assessment</th><th scope="col">Score</th><th scope="col">Percentage</th><th scope="col">Published</th></tr></thead>
                            <tbody>
                                @foreach ($grades as $grade)
                                    <tr>
                                        <th scope="row">{{ $grade['title'] }}</th>
                                        <td class="number">{{ $grade['score'] }} / {{ $grade['max_score'] }}</td>
                                        <td class="number">{{ round($grade['score'] / max(1, $grade['max_score']) * 100, 1) }}%</td>
                                        <td>{{ $grade['published_at']?->toFormattedDateString() ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <p class="muted">{{ $selected === null ? 'Your teacher hasn’t published any grades for you in this course yet.' : 'No grades have been published in this category yet.' }}</p>
            @endforelse
        </section>
    </div>
@endsection
