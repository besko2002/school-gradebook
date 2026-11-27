@extends('layouts.app')

@section('title', 'Published corrections · '.$snapshot['class_name'])

@section('content')
    <header class="hero">
        @if (auth()->user()->role === 'teacher')
            <a class="back" href="{{ route('quarters.show', $publication->gradebook) }}">← {{ $snapshot['quarter_name'] }} gradebook</a>
        @else
            <a class="back" href="{{ route('admin.classes.show', $publication->gradebook->class_id) }}">← {{ $snapshot['class_name'] }}</a>
        @endif
        <h1>{{ $snapshot['class_name'] }} · {{ $snapshot['quarter_name'] }} corrections</h1>
        <p>
            Published {{ $publication->published_at->toFormattedDateString() }} ·
            {{ $snapshot['semester_name'] }} · {{ $snapshot['school_year'] }}
        </p>
        <p class="muted">The original published snapshot is immutable. Corrections append a revision and recalculate with the frozen weights, maximums, and rounding policy.</p>
    </header>

    <section class="section panel" aria-labelledby="choose-student">
        <div class="section-heading"><h2 id="choose-student">Choose a student</h2></div>
        <form class="form" method="GET" action="{{ route('publication.corrections.show', $publication) }}">
            <div class="field">
                <label for="correction-student">Student in this published quarter</label>
                <select id="correction-student" name="student_id" required>
                    <option value="">Choose a student</option>
                    @foreach ($students as $student)
                        <option value="{{ $student['student_id'] }}" @selected($selected && (int) $selected->id === (int) $student['student_id'])>
                            {{ $student['name'] }} · {{ $student['grade'] }}%
                        </option>
                    @endforeach
                </select>
            </div>
            <div><button class="button secondary">Open student</button></div>
        </form>
    </section>

    @if (!$selected)
        <p class="panel empty">Choose a student to review the published scores and record a correction. The reason is visible only to authorized staff.</p>
    @else
        <div class="split">
            <section class="section panel" aria-labelledby="current-result">
                <div class="section-heading"><h2 id="current-result">Current result · {{ $current['grade'] }}%</h2></div>
                <p class="muted">
                    {{ $selected->name }} · {{ $selected->student_number ?? $selected->email }}
                    @if (!empty($current['correction']))
                        · Corrected {{ \Illuminate\Support\Carbon::parse($current['correction']['corrected_at'])->toFormattedDateString() }}
                        (revision {{ $current['correction']['revision'] }})
                    @endif
                </p>
                @include('quarters.breakdown', ['result' => $current])
            </section>

            <section class="section panel" aria-labelledby="semester-consistency">
                <div class="section-heading"><h2 id="semester-consistency">Semester card consistency</h2></div>
                @if (!$semesterPublication)
                    <p class="muted">No semester card has been published yet. A future semester publication will average the corrected quarter result.</p>
                @elseif (!$semesterCurrent)
                    <p class="muted">This student is not in the published semester card, so only the quarter revision will be recorded.</p>
                @else
                    <p>The published semester card is updated in the same transaction, for this student only.</p>
                    <dl class="detail-list">
                        <div><dt>Current semester grade</dt><dd>{{ $semesterCurrent['grade'] }}%</dd></div>
                        @if (!empty($semesterCurrent['correction']))
                            <div><dt>Last semester revision</dt><dd>#{{ $semesterCurrent['correction']['revision'] }} · {{ \Illuminate\Support\Carbon::parse($semesterCurrent['correction']['corrected_at'])->toFormattedDateString() }}</dd></div>
                        @endif
                    </dl>
                    <p><a href="{{ route('semester.report', $semesterPublication) }}">Open published semester card</a></p>
                @endif
            </section>
        </div>

        <section class="section panel" aria-labelledby="record-correction">
            <div class="section-heading"><h2 id="record-correction">Record a correction</h2></div>
            <p class="muted">Enter a score for every published assessment, including zero-weight categories. Scores must be whole numbers within each published maximum. The reason stays visible to authorized staff only; students and guardians see only the correction date and revision.</p>
            <form class="form" method="POST" action="{{ route('publication.corrections.store', $publication) }}">
                @csrf
                <input type="hidden" name="student_id" value="{{ $selected->id }}">
                <fieldset class="section">
                    <legend>Published scores</legend>
                    <div class="form-grid">
                        @foreach ($current['categories'] as $category)
                            @foreach ($category['scores'] as $item)
                                <div class="field">
                                    <label for="score-{{ $item['assessment_id'] }}">
                                        {{ $category['label'] }} · {{ $item['title'] }}
                                        <small>(max {{ $item['max_score'] }})</small>
                                    </label>
                                    <input
                                        id="score-{{ $item['assessment_id'] }}"
                                        name="scores[{{ $item['assessment_id'] }}]"
                                        type="number"
                                        min="0"
                                        max="{{ $item['max_score'] }}"
                                        step="1"
                                        value="{{ old('scores.'.$item['assessment_id'], $item['score']) }}"
                                        required
                                    >
                                    @error('scores.'.$item['assessment_id'])<small>{{ $message }}</small>@enderror
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </fieldset>
                <div class="field">
                    <label for="correction-reason">Reason for correction</label>
                    <textarea id="correction-reason" name="reason" minlength="10" maxlength="1000" required>{{ old('reason') }}</textarea>
                    <small>At least 10 characters. Visible to admins and the currently assigned teacher.</small>
                </div>
                <div class="actions">
                    <button class="button">Record correction</button>
                    <a class="button secondary" href="{{ route('publication.corrections.show', $publication) }}">Clear</a>
                </div>
            </form>
        </section>

        <section class="section panel" aria-labelledby="revision-history">
            <div class="section-heading">
                <h2 id="revision-history">Revision history</h2>
                <span class="badge">{{ $revisions->count() }} revision(s)</span>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Revision</th>
                            <th scope="col">Corrected</th>
                            <th scope="col">Score changes</th>
                            <th scope="col">Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($revisions as $revision)
                            <tr>
                                <th scope="row">#{{ $revision->revision_number }}</th>
                                <td>
                                    {{ $revision->corrected_at->toDayDateTimeString() }}
                                    <br><small>{{ $revision->correctedBy?->name ?? 'Staff' }}</small>
                                </td>
                                <td>
                                    <ul class="list">
                                        @foreach ($revision->changes as $change)
                                            <li>
                                                {{ $assessmentTitles[(int) $change['assessment_id']] ?? 'Assessment #'.$change['assessment_id'] }}:
                                                {{ $change['old_score'] }} → {{ $change['new_score'] }} / {{ $change['max_score'] }}
                                            </li>
                                        @endforeach
                                    </ul>
                                </td>
                                <td>{{ $revision->reason }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="muted">No corrections recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
